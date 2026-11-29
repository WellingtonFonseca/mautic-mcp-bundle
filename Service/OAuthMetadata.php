<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Service;

use Mautic\CoreBundle\Helper\CoreParametersHelper;
use Mautic\PluginBundle\Helper\IntegrationHelper;

/**
 * Public OAuth2 discovery documents for MCP clients (RFC 9728 and RFC 8414). They point to the OAuth2 server Mautic already has; clients
 * are registered by Controller/OAuthRegisterController.php (RFC 7591) and no secret is published. Served only while the MCP integration is published.
 */
class OAuthMetadata
{
    public const RESOURCE_PATH = '/api/mcp';
    public const REGISTER_PATH = '/oauth/mcp/register';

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
            // The token goes in the Authorization header only. It is valid for the whole /api, not only /api/mcp (no audience binding in core).
            'bearer_methods_supported' => ['header'],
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
            'registration_endpoint'                 => $this->getBaseUrl().self::REGISTER_PATH,
            'response_types_supported'              => ['code'],
            'grant_types_supported'                 => ['authorization_code', 'refresh_token'],
            'token_endpoint_auth_methods_supported' => ClientRegistrar::AUTH_METHODS,
            'code_challenge_methods_supported'      => [Pkce::METHOD],
        ];
    }
}
