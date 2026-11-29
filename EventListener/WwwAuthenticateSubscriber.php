<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\EventListener;

use MauticPlugin\MauticMcpBundle\Service\OAuthMetadata;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The 401 of /api/mcp (and only that route) tells an MCP client where the OAuth2 metadata is (RFC 9728, section 5.1). When the request
 * carried a Bearer token (bad or expired), it also says error="invalid_token" (RFC 6750, section 3.1) so the client refreshes or logs in again.
 */
class WwwAuthenticateSubscriber implements EventSubscriberInterface
{
    public function __construct(private OAuthMetadata $metadata)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::RESPONSE => 'onResponse',
        ];
    }

    public function onResponse(ResponseEvent $event): void
    {
        $response = $event->getResponse();
        if (!$event->isMainRequest() || Response::HTTP_UNAUTHORIZED !== $response->getStatusCode()) {
            return;
        }

        if (OAuthMetadata::RESOURCE_PATH !== rtrim($event->getRequest()->getPathInfo(), '/') || !$this->metadata->isPublished()) {
            return;
        }

        // Apache may keep Authorization out of the Symfony headers; core's OAuth2 library reads it the same way as the fallback below.
        $request       = $event->getRequest();
        $authorization = (string) ($request->headers->get('Authorization') ?? $request->server->get('REDIRECT_HTTP_AUTHORIZATION') ?? (function_exists('apache_request_headers') ? (array_change_key_case(apache_request_headers())['authorization'] ?? '') : ''));
        $error         = str_starts_with(strtolower($authorization), 'bearer ') ? 'error="invalid_token", ' : '';

        $response->headers->set('WWW-Authenticate', sprintf('Bearer %sresource_metadata="%s"', $error, $this->metadata->getProtectedResourceMetadataUrl()));
    }
}
