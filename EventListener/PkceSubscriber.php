<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\EventListener;

use MauticPlugin\MauticMcpBundle\Service\ClientRegistrar;
use MauticPlugin\MauticMcpBundle\Service\OAuthMetadata;
use MauticPlugin\MauticMcpBundle\Service\Pkce;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\InputBag;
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
 *   through (hand-made clients, e.g. n8n). Clients made by dynamic registration (ClientRegistrar) must always use PKCE. Other grants (client_credentials, refresh_token) are never touched.
 */
class PkceSubscriber implements EventSubscriberInterface
{
    private const AUTHORIZE_PATH = '/oauth/v2/authorize';
    private const TOKEN_PATH     = '/oauth/v2/token';
    private const SESSION_KEY    = 'mautic_mcp_pkce';
    private const PENDING_TTL    = 900;

    public function __construct(private OAuthMetadata $metadata, private Pkce $pkce, private ClientRegistrar $registrar)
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

        // The consent form POST nests client_id (like FOS AuthorizeController does): fall back to the form.
        $form     = $request->request->all('fos_oauth_server_authorize_form');
        $clientId = $request->get('client_id') ?? ($form['client_id'] ?? null);
        $all      = $request->getSession()->get(self::SESSION_KEY);
        if (!is_string($clientId) || !is_array($all)) {
            return;
        }

        parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $query);
        $code = $query['code'] ?? null;
        if (!is_string($code) || '' === $code) {
            return;
        }
        // The redirect echoes the flow's state: it picks this flow's pending challenge among the client's flows.
        $state = $query['state'] ?? null;
        $key   = self::key($clientId, is_string($state) ? $state : null);
        if (!is_array($all[$key] ?? null)) {
            return;
        }

        // Expired but matched: bind anyway (the verifier is still required), never hand out an unbound code.
        $this->pkce->remember($code, $all[$key]['challenge']);
        unset($all[$key]);
        $request->getSession()->set(self::SESSION_KEY, $all);
    }

    private static function key(string $clientId, ?string $state): string
    {
        return $clientId."\0".($state ?? '');
    }

    private function onAuthorizeRequest(Request $request): ?Response
    {
        if (!$request->hasSession()) {
            return null;
        }
        $session = $request->getSession();

        $challenge = $request->get('code_challenge');
        if (null === $challenge) {
            $clientId = $request->get('client_id');
            if (is_string($clientId) && $this->registrar->isRegisteredClient($clientId)) {
                return $this->error('invalid_request', 'code_challenge is required for this client (PKCE, S256).');
            }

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

        // One pending challenge per client_id + state, so another authorize flow in the same session cannot clear or replace it.
        $all = $session->get(self::SESSION_KEY);
        $all = is_array($all) ? array_filter($all, static fn ($p) => is_array($p) && ($p['at'] ?? 0) >= time() - self::PENDING_TTL) : [];
        $all[self::key($clientId, is_string($state) ? $state : null)] = ['challenge' => $challenge, 'at' => time()];
        $session->set(self::SESSION_KEY, $all);

        return null;
    }

    private function onTokenRequest(Request $request): ?Response
    {
        // Same source as the OAuth2 server: body on POST, query on GET. Never mix them (query could hide the real grant).
        $bag = $this->tokenBag($request);
        if ('authorization_code' !== $bag->get('grant_type')) {
            return null;
        }

        $code = $bag->get('code');
        if (!is_string($code) || '' === $code) {
            return null;
        }

        $challenge = $this->pkce->find($code);
        if (null === $challenge) {
            $clientId = $this->tokenClientId($request);
            if (null !== $clientId && $this->registrar->isRegisteredClient($clientId)) {
                return $this->error('invalid_grant', 'This client must use PKCE: the code was issued without a code_challenge.');
            }

            return null;
        }
        if (Pkce::BURNED === $challenge) {
            return $this->error('invalid_grant', 'The authorization code was already used.');
        }
        $this->pkce->burn($code);

        $verifier = $bag->get('code_verifier');
        if (!is_string($verifier) || !$this->pkce->verify($challenge, $verifier)) {
            return $this->error('invalid_grant', 'The code_verifier does not match the code_challenge.');
        }

        return null;
    }

    /**
     * client_id of a token request: the user of an HTTP Basic header (client_secret_basic) first, then the form field.
     * Same order as FOS OAuth2::getClientCredentials, so a conflicting body client_id cannot hide a registered client.
     */
    private function tokenClientId(Request $request): ?string
    {
        $clientId = $request->getUser() ?? $this->tokenBag($request)->get('client_id');

        return is_string($clientId) && '' !== $clientId ? $clientId : null;
    }

    private function tokenBag(Request $request): InputBag
    {
        return $request->isMethod('POST') ? $request->request : $request->query;
    }

    private function error(string $error, string $description): JsonResponse
    {
        $response = new JsonResponse(['error' => $error, 'error_description' => $description], Response::HTTP_BAD_REQUEST);
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('Pragma', 'no-cache');

        return $response;
    }
}
