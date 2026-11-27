<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\EventListener;

use MauticPlugin\MauticMcpBundle\Service\OAuthMetadata;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The 401 of /api/mcp (and only that route) tells an MCP client where the OAuth2 metadata is (RFC 9728, section 5.1).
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

        $response->headers->set('WWW-Authenticate', sprintf('Bearer resource_metadata="%s"', $this->metadata->getProtectedResourceMetadataUrl()));
    }
}
