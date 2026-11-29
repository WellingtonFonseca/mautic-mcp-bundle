<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Service;

use Mautic\CoreBundle\Helper\CoreParametersHelper;
use Mautic\PluginBundle\Helper\IntegrationHelper;

/**
 * Public OAuth2 discovery documents for MCP clients (RFC 9728 and RFC 8414). They point to the OAuth2 server Mautic already has; nothing
 * is registered here (no dynamic client registration) and no secret is published. Served only while the MCP integration is published.
 */
class OAuthMetadata
{
    public const RESOURCE_PATH = '/api/mcp';

    public function __construct(private CoreParametersHelper $coreParametersHelper, private ?IntegrationHelper $integrationHelper = null)
    {
    }

    public function isPublished(): bool
    {
        if (null === $this->integrationHelper) {
            return true;
        }

        $integration = $this->integrationHelper->getIntegrationObject('MauticMcp');

        return $integration && $integration->getIntegrationSettings()->getIsPublished();
    }

    public function getBaseUrl(): string
    {
        return rtrim((string) $this->coreParametersHelper->get('site_url'), '/');
    }

    public function getProtectedResourceMetadataUrl(): string
    {
        return $this->getBaseUrl().'/.well-known/oauth-protected-resource'.self::RESOURCE_PATH;
    }

    /**
     * @return array<string, mixed>
     */
    public function protectedResource(): array
    {
        return [
            'resource'              => $this->getBaseUrl().self::RESOURCE_PATH,
            'authorization_servers' => [$this->getBaseUrl()],
        ];
    }

    /**
     * Grant types are the ones a Mautic 5.2 OAuth2 client is created with. Mautic's OAuth2 (FOSOAuthServer) does not check PKCE;
     * Service/Pkce.php + EventListener/PkceSubscriber.php add S256.
     *
     * @return array<string, mixed>
     */
    public function authorizationServer(): array
    {
        return [
            'issuer'                                => $this->getBaseUrl(),
            'authorization_endpoint'                => $this->getBaseUrl().'/oauth/v2/authorize',
            'token_endpoint'                        => $this->getBaseUrl().'/oauth/v2/token',
            'response_types_supported'              => ['code'],
            'grant_types_supported'                 => ['authorization_code', 'refresh_token'],
            'token_endpoint_auth_methods_supported' => ['client_secret_post'],
            'code_challenge_methods_supported'      => [Pkce::METHOD],
        ];
    }
}
