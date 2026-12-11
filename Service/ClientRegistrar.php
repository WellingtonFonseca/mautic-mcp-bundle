<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Service;

use Doctrine\ORM\EntityManagerInterface;
use Mautic\ApiBundle\Entity\oAuth2\Client;
use Mautic\CoreBundle\Helper\CacheStorageHelper;
use Mautic\CoreBundle\Helper\CoreParametersHelper;
use MauticPlugin\MauticMcpBundle\Exception\RegistrationException;

/**
 * Dynamic client registration (RFC 7591) for MCP clients. Reuses the client of an earlier registration with the same name and redirect URIs only when the caller proves ownership by sending that client's client_id and client_secret, else creates a core OAuth2 client with the grants authorization_code and
 * refresh_token only (never client_credentials) and no role (the role comes from the user who logs in). Each client created here is
 * marked in the plugin table `mcp_oauth_client`, created on first use (the plugin has no migrations), so PkceSubscriber can require PKCE
 * for it while hand-made clients (e.g. n8n) stay untouched.
 */
class ClientRegistrar
{
    public const RATE_LIMIT  = 20;
    public const RATE_WINDOW = 3600;
    /** Registrations accepted per hour across all addresses (stops a botnet or IPv6 rotation from flooding the client table). */
    public const GLOBAL_RATE_LIMIT = 200;
    /** Operator parameter (local.php): comma list or array of hosts a registered https redirect URI may use. */
    public const HOSTS_PARAM = 'mcp_dcr_redirect_hosts';
    public const DEFAULT_REDIRECT_HOSTS = ['claude.ai', 'claude.com', 'chatgpt.com', 'vscode.dev'];

    private const TABLE      = 'mcp_oauth_client';
    private const RATE_KEY   = 'mcp_dcr_rate_';
    private const GLOBAL_KEY = 'mcp_dcr_rate_global';
    private const AUTH_POST  = 'client_secret_post';
    private const AUTH_BASIC = 'client_secret_basic';

    public const AUTH_METHODS = [self::AUTH_POST, self::AUTH_BASIC];
    public const GRANTS       = ['authorization_code', 'refresh_token'];

    public function __construct(private EntityManagerInterface $em, private CacheStorageHelper $cache, private ?CoreParametersHelper $params = null)
    {
    }

    /**
     * Counts one registration attempt of the IP (IPv6: its /64 network) and one global attempt; false when either is over its hourly limit.
     */
    public function allow(string $ip): bool
    {
        $keys = [
            self::RATE_KEY.hash('sha256', self::rateSubject($ip)) => self::RATE_LIMIT,
            self::GLOBAL_KEY                                      => self::GLOBAL_RATE_LIMIT,
        ];
        // Fixed window: the key carries the window number, so a bucket expires with its window whatever the traffic.
        $bucket = intdiv(time(), self::RATE_WINDOW);
        $counts = [];
        foreach ($keys as $key => $limit) {
            $hits = $this->cache->get($key.'_'.$bucket);
            $counts[$key] = is_numeric($hits) ? (int) $hits : 0;
            if ($counts[$key] >= $limit) {
                return false; // nothing is charged when any limit is full
            }
        }
        foreach ($counts as $key => $hits) {
            $this->cache->set($key.'_'.$bucket, $hits + 1, self::RATE_WINDOW);
        }

        return true;
    }

    /**
     * IPv4 stays as is; an IPv6 address is reduced to its /64 prefix (one subscriber owns a whole /64, so per-address keys are free to rotate).
     */
    public static function rateSubject(string $ip): string
    {
        $bin = @inet_pton($ip);
        if (false === $bin || 16 !== strlen($bin)) {
            return $ip;
        }
        // IPv4-mapped (::ffff:a.b.c.d) counts as the IPv4 address.
        if (str_starts_with($bin, str_repeat("\0", 10)."\xff\xff")) {
            return (string) inet_ntop(substr($bin, 12));
        }

        return bin2hex(substr($bin, 0, 8)).'/64';
    }

    /**
     * @return string[] lower-case hosts allowed for https redirect URIs
     */
    public function allowedRedirectHosts(): array
    {
        $value = $this->params?->get(self::HOSTS_PARAM, self::DEFAULT_REDIRECT_HOSTS) ?? self::DEFAULT_REDIRECT_HOSTS;
        if (is_string($value)) {
            $value = explode(',', $value);
        }
        if (!is_array($value)) {
            return self::DEFAULT_REDIRECT_HOSTS;
        }

        return array_values(array_filter(array_map(static fn ($h) => is_string($h) ? strtolower(trim($h)) : '', $value)));
    }

    /**
     * @param array<string, mixed> $metadata the decoded request body
     *
     * @return array<string, mixed> the RFC 7591 response
     *
     * @throws RegistrationException
     */
    public function register(array $metadata): array
    {
        $redirectUris = $metadata['redirect_uris'] ?? null;
        if (!is_array($redirectUris) || [] === $redirectUris || count($redirectUris) > 10) {
            throw new RegistrationException('invalid_redirect_uri', 'redirect_uris is required: a list of 1 to 10 URIs.');
        }
        foreach ($redirectUris as $uri) {
            if (!is_string($uri) || !self::isAllowedRedirectUri($uri, $this->allowedRedirectHosts())) {
                throw new RegistrationException('invalid_redirect_uri', 'Each redirect URI must be https on a host the operator allows (parameter '.self::HOSTS_PARAM.'), or http on localhost / 127.0.0.1 / [::1] (any port), without a fragment.');
            }
        }
        $redirectUris = array_values(array_unique($redirectUris));

        $grants = $metadata['grant_types'] ?? self::GRANTS;
        if (!is_array($grants) || [] === $grants || array_diff($grants, self::GRANTS)) {
            throw new RegistrationException('invalid_client_metadata', 'grant_types may only contain authorization_code and refresh_token.');
        }
        $grants = array_values(array_unique($grants));

        $responseTypes = $metadata['response_types'] ?? ['code'];
        if (!is_array($responseTypes) || ['code'] !== array_values(array_unique($responseTypes))) {
            throw new RegistrationException('invalid_client_metadata', 'response_types may only be ["code"].');
        }

        $authMethod = $metadata['token_endpoint_auth_method'] ?? self::AUTH_POST;
        if (!is_string($authMethod) || !in_array($authMethod, self::AUTH_METHODS, true)) {
            throw new RegistrationException('invalid_client_metadata', 'token_endpoint_auth_method must be client_secret_post or client_secret_basic.');
        }

        $clientName = $metadata['client_name'] ?? 'MCP client';
        if (!is_string($clientName)) {
            throw new RegistrationException('invalid_client_metadata', 'client_name must be a string.');
        }
        $clientName = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $clientName));
        $clientName = mb_substr('' === $clientName ? 'MCP client' : $clientName, 0, 100);

        // DDL first: it commits implicitly in MySQL, so it must not run inside the transaction below.
        $this->ensureTable();

        $client = $this->findExisting('MCP · '.$clientName, $redirectUris, $metadata['client_id'] ?? null, $metadata['client_secret'] ?? null);
        if (null !== $client) {
            return $this->response($client, $clientName, $redirectUris, $grants, $authMethod);
        }

        $client = new Client();
        $client->setName('MCP · '.$clientName);
        $client->setRedirectUris($redirectUris);

        // Client row and PKCE marker are persisted together: no marker means PKCE would not be enforced.
        $connection = $this->em->getConnection();
        $connection->beginTransaction();
        try {
            $this->em->persist($client);
            $this->em->flush();
            $connection->insert($this->table(), ['client_id' => $client->getId(), 'created_at' => date('Y-m-d H:i:s')]);
            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();
            $this->em->clear();

            throw $e;
        }

        return $this->response($client, $clientName, $redirectUris, $grants, $authMethod);
    }

    /**
     * A client made by a previous registration with the same name and the same redirect URIs (any order), so a client that registers again
     * (new AI session) keeps its client_id. Only registered clients match, never hand-made ones (e.g. n8n). The registration endpoint is
     * unauthenticated, so the existing secret is never handed to a caller that does not already hold it: the caller must send the
     * client_id and client_secret of that client (proof of ownership); otherwise a new client is created.
     *
     * @param string[] $redirectUris
     */
    private function findExisting(string $name, array $redirectUris, mixed $proofId, mixed $proofSecret): ?Client
    {
        if (!is_string($proofId) || !is_string($proofSecret) || '' === $proofId || '' === $proofSecret) {
            return null;
        }
        $connection = $this->em->getConnection();
        $ids        = $connection->fetchFirstColumn('SELECT client_id FROM '.$this->table().' ORDER BY client_id');
        if ([] === $ids) {
            return null;
        }
        $wanted = $redirectUris;
        sort($wanted);
        foreach ($this->em->getRepository(Client::class)->findBy(['id' => $ids, 'name' => $name], ['id' => 'ASC']) as $candidate) {
            $have = array_values(array_unique((array) $candidate->getRedirectUris()));
            sort($have);
            if ($have === $wanted && hash_equals((string) $candidate->getPublicId(), $proofId) && hash_equals((string) $candidate->getSecret(), $proofSecret)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @param string[] $redirectUris
     * @param string[] $grants
     *
     * @return array<string, mixed>
     */
    private function response(Client $client, string $clientName, array $redirectUris, array $grants, string $authMethod): array
    {
        return [
            'client_id'                  => $client->getPublicId(),
            'client_secret'              => $client->getSecret(),
            'client_id_issued_at'        => time(),
            'client_secret_expires_at'   => 0,
            'client_name'                => $clientName,
            'redirect_uris'              => $redirectUris,
            'grant_types'                => $grants,
            'response_types'             => ['code'],
            'token_endpoint_auth_method' => $authMethod,
        ];
    }

    /**
     * True when the OAuth2 client_id ("<id>_<randomId>") belongs to a client created by registration.
     */
    public function isRegisteredClient(string $publicClientId): bool
    {
        if (1 !== preg_match('/^(\d+)_/', $publicClientId, $m)) {
            return false;
        }

        try {
            $connection = $this->em->getConnection();
            if (!$connection->createSchemaManager()->tablesExist([$this->table()])) {
                // Table not created yet: nothing was ever registered.
                return false;
            }

            return false !== $connection->fetchOne('SELECT client_id FROM '.$this->table().' WHERE client_id = ?', [(int) $m[1]]);
        } catch (\Throwable) {
            // Fail closed: on a DB error treat the client as registered, so PKCE is still required.
            return true;
        }
    }

    /**
     * @param string[]|null $allowedHosts hosts accepted for https (exact match, case-insensitive); null = the defaults
     */
    public static function isAllowedRedirectUri(string $uri, ?array $allowedHosts = null): bool
    {
        $parts = parse_url($uri);
        if (!is_array($parts) || isset($parts['fragment']) || str_contains($uri, '#') || !isset($parts['scheme'], $parts['host']) || strlen($uri) > 2000) {
            return false;
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        if ('https' === $parts['scheme']) {
            return in_array(strtolower($parts['host']), $allowedHosts ?? self::DEFAULT_REDIRECT_HOSTS, true);
        }

        return 'http' === $parts['scheme'] && in_array($parts['host'], ['localhost', '127.0.0.1', '[::1]'], true);
    }

    private function table(): string
    {
        return (defined('MAUTIC_TABLE_PREFIX') ? MAUTIC_TABLE_PREFIX : '').self::TABLE;
    }

    private function ensureTable(): void
    {
        $this->em->getConnection()->executeStatement(
            'CREATE TABLE IF NOT EXISTS '.$this->table().' (client_id INT UNSIGNED NOT NULL PRIMARY KEY, created_at DATETIME NOT NULL) DEFAULT CHARACTER SET utf8mb4'
        );
    }
}
