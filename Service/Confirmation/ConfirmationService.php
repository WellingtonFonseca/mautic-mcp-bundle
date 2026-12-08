<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Service\Confirmation;

use Doctrine\DBAL\Connection;
use FOS\OAuthServerBundle\Model\AccessTokenManagerInterface;
use Mautic\CoreBundle\Helper\EncryptionHelper;
use Mautic\UserBundle\Entity\User;
use MauticPlugin\MauticMcpBundle\Exception\ConfirmationException;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * The confirmation keys of the dryRun flow: a write tool (or REST route) that ran as dryRun stores its arguments under a random UUID; the user
 * answers "sim" (apply) or "não" (discard) for that key. A key is valid 7 days, for one user (and one OAuth client when there is one), and is
 * deleted only after the apply succeeded (it is claimed before applying and put back when the apply fails or is blocked). The stored arguments are encrypted (they can hold passwords).
 */
class ConfirmationService
{
    public const TABLE       = 'mcp_confirmations';
    public const TTL_DAYS     = 7;
    public const CHANNEL_MCP  = 'mcp';
    public const CHANNEL_REST = 'rest';

    public function __construct(private Connection $db, private EncryptionHelper $encryption, private TokenStorageInterface $tokens, private AccessTokenManagerInterface $accessTokens, private ?string $tablePrefix = null)
    {
    }

    /**
     * Stores the simulation and returns the key. Expired keys of everyone are purged first.
     *
     * @param array<string, mixed> $args   the arguments of the call, without dryRun
     * @param array<string, mixed> $report the dryRun report
     * @param string[]             $fingerprintIgnore top-level report fields that change on every run
     *
     * @return array{key: string, expiresAt: string}
     */
    public function issue(string $tool, array $args, array $report, string $channel, array $fingerprintIgnore = []): array
    {
        $this->purge();
        $key     = $this->uuid();
        $now     = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $expires = $now->modify('+'.self::TTL_DAYS.' days');

        $this->db->insert($this->table(), [
            'id'          => $key,
            'tool'        => $tool,
            'args'        => $this->encryption->encrypt($args),
            'fingerprint' => $this->fingerprint($report, $fingerprintIgnore),
            'user_id'     => $this->userId(),
            'client_id'   => $this->clientId(),
            'channel'     => $channel,
            'created_at'  => $now->format('Y-m-d H:i:s'),
            'expires_at'  => $expires->format('Y-m-d H:i:s'),
        ]);

        return ['key' => $key, 'expiresAt' => $expires->format(\DATE_ATOM)];
    }

    /**
     * The REST routes' helper: a report that ran as dryRun gets a "confirmation" block ({key, expiresAt, howTo}); any other report is unchanged.
     *
     * @param array<string, mixed> $report
     * @param array<string, mixed> $body   the request body (dryRun is not stored)
     *
     * @return array<string, mixed>
     */
    public function withKey(array $report, string $tool, array $body, bool $dryRun): array
    {
        if (!$dryRun) {
            return $report;
        }
        unset($body['dryRun']);
        $issued = $this->issue($tool, $body, $report, self::CHANNEL_REST);
        $report['confirmation'] = $issued + ['howTo' => 'POST /api/confirmations/'.$issued['key'].' {"decision":"sim"} applies the simulation; "não" discards it.'];

        return $report;
    }

    /**
     * The row of the key for the current user (and client), still valid. Anything else gives the same error, so a key cannot be probed.
     *
     * @return array{id: string, tool: string, args: array<string, mixed>, fingerprint: string, channel: string, expiresAt: string, row: array<string, mixed>}
     */
    public function load(string $key): array
    {
        $row = preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $key)
            ? $this->db->fetchAssociative('SELECT * FROM '.$this->table().' WHERE id = ? AND expires_at > ?', [$key, $this->nowSql()])
            : false;

        $clientId = $this->clientId();
        if (!is_array($row) || (int) $row['user_id'] !== $this->userId() || ($row['client_id'] ?? null) !== $clientId) {
            throw new ConfirmationException();
        }
        $args = $this->encryption->decrypt((string) $row['args']);

        return [
            'id'          => (string) $row['id'],
            'tool'        => (string) $row['tool'],
            'args'        => is_array($args) ? $args : [],
            'fingerprint' => (string) $row['fingerprint'],
            'channel'     => (string) $row['channel'],
            'expiresAt'   => (new \DateTimeImmutable((string) $row['expires_at'], new \DateTimeZone('UTC')))->format(\DATE_ATOM),
            'row'         => $row,
        ];
    }

    /**
     * The user's answer for a key. "não": the key is deleted. "sim": the operation is simulated again; when the report differs from the one the
     * user saw, the old key is deleted and a new report with a NEW key is returned (nothing is applied); when it is the same, the operation
     * runs for real and the key is consumed only after it succeeded (an exception from $run leaves the key valid for a retry).
     *
     * @param callable(string, array<string, mixed>, bool): array<string, mixed> $run          (tool, args, dryRun) => report; runs as the current user
     * @param string[]                                                           $fingerprintIgnore
     *
     * @return array<string, mixed> {status: applied|blocked|changed|discarded, result|report, confirmation?}
     */
    public function answer(string $key, string $decision, callable $run, array $fingerprintIgnore = []): array
    {
        $apply = match (mb_strtolower(trim($decision))) {
            'sim', 'yes' => true,
            'não', 'nao', 'no' => false,
            default => throw new ConfirmationException('Decision must be "sim", "não", "yes" or "no".', 400),
        };
        $row = $this->load($key);
        if (!$apply) {
            $this->discard($key);

            return ['status' => 'discarded'];
        }

        // Claim the key first (atomic DELETE): of two concurrent "sim" only one gets it and applies.
        if (!$this->consume($key)) {
            throw new ConfirmationException();
        }

        try {
            $report = $run($row['tool'], $row['args'], true);
            if ($this->fingerprint($report, $fingerprintIgnore) !== $row['fingerprint']) {
                return ['status' => 'changed', 'report' => $report, 'confirmation' => $this->issue($row['tool'], $row['args'], $report, $row['channel'], $fingerprintIgnore)];
            }

            $result = $run($row['tool'], $row['args'], false);
        } catch (\Throwable $e) {
            $this->restore($row['row']);

            throw $e;
        }

        if ($this->blocked($result)) {
            $this->restore($row['row']);

            return ['status' => 'blocked', 'result' => $result];
        }

        return ['status' => 'applied', 'result' => $result];
    }

    /**
     * @param array<string, mixed> $result
     */
    private function blocked(array $result): bool
    {
        return false === ($result['applied'] ?? null) || !empty($result['blockedBy']);
    }

    /**
     * Puts a claimed key back (the apply failed or was blocked), so the user can retry until it expires.
     *
     * @param array<string, mixed> $row
     */
    private function restore(array $row): void
    {
        try {
            $this->db->insert($this->table(), $row);
        } catch (\Throwable) {
            // the row is back already, or the table is gone: nothing to restore
        }
    }

    /**
     * Adds arguments to the stored call of a key (for the current user), for data the route took out of the body before the dry run.
     *
     * @param array<string, mixed> $extra
     */
    public function amendArgs(string $key, array $extra): void
    {
        $row = $this->load($key);
        $this->db->update($this->table(), ['args' => $this->encryption->encrypt($extra + $row['args'])], ['id' => $key]);
    }

    /** Deletes the key (the user answered "não", or the data changed and a new key replaces it). */
    public function discard(string $key): void
    {
        $this->db->delete($this->table(), ['id' => $key]);
    }

    /** Deletes the key after a successful apply. Atomic: false when another call consumed it first or it expired. */
    public function consume(string $key): bool
    {
        return 1 === $this->db->executeStatement('DELETE FROM '.$this->table().' WHERE id = ? AND expires_at > ?', [$key, $this->nowSql()]);
    }

    /** Deletes the expired keys; returns how many. */
    public function purge(): int
    {
        return (int) $this->db->executeStatement('DELETE FROM '.$this->table().' WHERE expires_at <= ?', [$this->nowSql()]);
    }

    /**
     * sha256 of the canonical JSON (keys sorted at every level) of the report minus the ignored top-level fields and the "confirmation" block.
     *
     * @param array<string, mixed> $report
     * @param string[]             $ignore
     */
    public function fingerprint(array $report, array $ignore = []): string
    {
        foreach (array_merge($ignore, ['confirmation']) as $field) {
            unset($report[$field]);
        }

        return hash('sha256', (string) json_encode($this->sorted($report), \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES));
    }

    private function sorted(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        $value = array_map(fn ($v) => $this->sorted($v), $value);
        if (!array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }

    private function table(): string
    {
        return ($this->tablePrefix ?? '').self::TABLE;
    }

    private function nowSql(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
    }

    /** The id of the logged user (0 for none). */
    public function userId(): int
    {
        $user = $this->tokens->getToken()?->getUser();

        return $user instanceof User ? (int) $user->getId() : 0;
    }

    /** The OAuth2 client of the bearer token; null for basic auth or a session. */
    public function clientId(): ?string
    {
        $token = $this->tokens->getToken();
        if (null === $token || !method_exists($token, 'getToken') || !is_string($raw = $token->getToken()) || '' === $raw) {
            return null;
        }
        $access = $this->accessTokens->findTokenByToken($raw);
        $client = null !== $access && method_exists($access, 'getClient') ? $access->getClient() : null;
        $id     = is_object($client) && method_exists($client, 'getId') ? $client->getId() : null;

        return null === $id ? null : (string) $id;
    }

    private function uuid(): string
    {
        $b    = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0F) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3F) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }
}
