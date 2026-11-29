<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Service;

use Mautic\CoreBundle\Helper\CacheStorageHelper;

/**
 * PKCE (RFC 7636), S256 only. Remembers which authorization code was issued for which code_challenge, until the code is exchanged.
 * Stored in core's cache storage (database adaptor, shared by all PHP processes). The auth code lives 30 s in the OAuth2 library,
 * so the entry gets a slightly longer TTL.
 */
class Pkce
{
    public const METHOD = 'S256';

    public const BURNED = '!burned';

    private const TTL        = 120;
    private const KEY_PREFIX = 'mcp_pkce_';

    public function __construct(private CacheStorageHelper $cache)
    {
    }

    public function isValidChallenge(string $challenge): bool
    {
        return 1 === preg_match('/^[A-Za-z0-9\-._~]{43,128}$/', $challenge);
    }

    public function isValidVerifier(string $verifier): bool
    {
        return 1 === preg_match('/^[A-Za-z0-9\-._~]{43,128}$/', $verifier);
    }

    public function computeChallenge(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    public function remember(string $code, string $challenge): void
    {
        $this->cache->set(self::KEY_PREFIX.hash('sha256', $code), $challenge, self::TTL);
    }

    /**
     * Stored challenge of the code: null = the code has no challenge (hand-made client, D1); BURNED = a token request already used it.
     */
    public function find(string $code): ?string
    {
        $value = $this->cache->get(self::KEY_PREFIX.hash('sha256', $code));

        return is_string($value) && '' !== $value ? $value : null;
    }

    /**
     * Single attempt: after the first token request for the code, right or wrong, every later one is refused (the OAuth2 library
     * may still accept the code, so the entry is kept as a marker instead of being deleted).
     */
    public function burn(string $code): void
    {
        $this->cache->set(self::KEY_PREFIX.hash('sha256', $code), self::BURNED, self::TTL);
    }

    public function verify(string $challenge, string $verifier): bool
    {
        return $this->isValidVerifier($verifier) && hash_equals($challenge, $this->computeChallenge($verifier));
    }
}
