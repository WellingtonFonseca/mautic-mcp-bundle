<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\EventListener;

use MauticPlugin\MauticMcpBundle\Service\OAuthMetadata;
use MauticPlugin\MauticMcpBundle\Service\Pkce;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * PKCE S256 on Mautic's OAuth2 authorization code flow (core does not check it).
 * - /oauth/v2/authorize: code_challenge is checked and kept in the session (login and consent are separate requests).
 * - the redirect that carries `code=`: code -> challenge is stored.
 * - /oauth/v2/token (authorization_code): a code with a challenge needs the right code_verifier. A code without challenge is let
 *   through (hand-made clients, e.g. n8n). Other grants (client_credentials, refresh_token) are never touched.
 */
class PkceSubscriber implements EventSubscriberInterface
{
    private const AUTHORIZE_PATH = '/oauth/v2/authorize';
    private const TOKEN_PATH     = '/oauth/v2/token';
    private const SESSION_KEY    = 'mautic_mcp_pkce';
    private const PENDING_TTL    = 900;

    public function __construct(private OAuthMetadata $metadata, private Pkce $pkce)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            // After the session starts (128), before the firewall (8) sends an anonymous user to the login form.
            KernelEvents::REQUEST  => ['onRequest', 20],
            KernelEvents::RESPONSE => 'onResponse',
        ];
    }

    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest()) {
            return;
        }

        $path = rtrim($request->getPathInfo(), '/');
        if (self::AUTHORIZE_PATH !== $path && self::TOKEN_PATH !== $path) {
            return;
        }
        if (!$this->metadata->isPublished()) {
            return;
        }

        $response = self::AUTHORIZE_PATH === $path ? $this->onAuthorizeRequest($request) : $this->onTokenRequest($request);
        if (null !== $response) {
            $event->setResponse($response);
        }
    }

    public function onResponse(ResponseEvent $event): void
    {
        $request  = $event->getRequest();
        $response = $event->getResponse();
        if (!$event->isMainRequest() || self::AUTHORIZE_PATH !== rtrim($request->getPathInfo(), '/') || !$response->isRedirection() || !$request->hasSession()) {
            return;
        }

        $clientId = $request->get('client_id');
        $all      = $request->getSession()->get(self::SESSION_KEY);
        if (!is_string($clientId) || !is_array($all) || !is_array($all[$clientId] ?? null)) {
            return;
        }
        $pending = $all[$clientId];

        parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $query);
        $code = $query['code'] ?? null;
        if (!is_string($code) || '' === $code) {
            return;
        }
        // The redirect echoes the flow's state: a pending challenge of another flow of the same client is not ours.
        if (($pending['state'] ?? null) !== ($query['state'] ?? null) || ($pending['at'] ?? 0) < time() - self::PENDING_TTL) {
            return;
        }

        $this->pkce->remember($code, $pending['challenge']);
        unset($all[$clientId]);
        $request->getSession()->set(self::SESSION_KEY, $all);
    }

    private function onAuthorizeRequest(Request $request): ?Response
    {
        if (!$request->hasSession()) {
            return null;
        }
        $session = $request->getSession();

        $challenge = $request->get('code_challenge');
        if (null === $challenge) {
            return null;
        }

        if (Pkce::METHOD !== $request->get('code_challenge_method')) {
            return $this->error('invalid_request', 'Only code_challenge_method=S256 is supported.');
        }
        if (!is_string($challenge) || !$this->pkce->isValidChallenge($challenge)) {
            return $this->error('invalid_request', 'Invalid code_challenge.');
        }

        $clientId = $request->get('client_id');
        if (!is_string($clientId) || '' === $clientId) {
            return null;
        }
        $state = $request->get('state');

        // One pending challenge per client_id, so another authorize flow in the same session cannot clear or replace it.
        $all = $session->get(self::SESSION_KEY);
        $all = is_array($all) ? array_filter($all, static fn ($p) => is_array($p) && ($p['at'] ?? 0) >= time() - self::PENDING_TTL) : [];
        $all[$clientId] = ['challenge' => $challenge, 'state' => is_string($state) ? $state : null, 'at' => time()];
        $session->set(self::SESSION_KEY, $all);

        return null;
    }

    private function onTokenRequest(Request $request): ?Response
    {
        if (!$request->isMethod('POST') || 'authorization_code' !== $request->request->get('grant_type')) {
            return null;
        }

        $code = $request->request->get('code');
        if (!is_string($code) || '' === $code) {
            return null;
        }

        $challenge = $this->pkce->find($code);
        if (null === $challenge) {
            return null;
        }
        if (Pkce::BURNED === $challenge) {
            return $this->error('invalid_grant', 'The authorization code was already used.');
        }
        $this->pkce->burn($code);

        $verifier = $request->request->get('code_verifier');
        if (!is_string($verifier) || !$this->pkce->verify($challenge, $verifier)) {
            return $this->error('invalid_grant', 'The code_verifier does not match the code_challenge.');
        }

        return null;
    }

    private function error(string $error, string $description): JsonResponse
    {
        $response = new JsonResponse(['error' => $error, 'error_description' => $description], Response::HTTP_BAD_REQUEST);
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('Pragma', 'no-cache');

        return $response;
    }
}
