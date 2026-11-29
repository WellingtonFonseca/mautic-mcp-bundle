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
     * Single use: the entry is gone after this call, right or wrong. Null = the code has no challenge (hand-made client, D1).
     */
    public function consume(string $code): ?string
    {
        $key       = self::KEY_PREFIX.hash('sha256', $code);
        $challenge = $this->cache->get($key);
        if (!is_string($challenge) || '' === $challenge) {
            return null;
        }
        $this->cache->delete($key);

        return $challenge;
    }

    public function verify(string $challenge, string $verifier): bool
    {
        return $this->isValidVerifier($verifier) && hash_equals($challenge, $this->computeChallenge($verifier));
    }
}
