<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Service;

use Mautic\CoreBundle\Helper\CoreParametersHelper;
use Mautic\PluginBundle\Entity\Integration;
use Mautic\PluginBundle\Helper\IntegrationHelper;
use Mautic\PluginBundle\Integration\AbstractIntegration;
use MauticPlugin\MauticMcpBundle\Service\OAuthMetadata;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('area:mcp')]
#[Group('risk:FLUXO')]
class OAuthMetadataTest extends TestCase
{
    private function metadata(string $siteUrl, ?bool $published = null): OAuthMetadata
    {
        $params = $this->createMock(CoreParametersHelper::class);
        $params->method('get')->with('site_url')->willReturn($siteUrl);

        if (null === $published) {
            return new OAuthMetadata($params);
        }

        $settings = $this->createMock(Integration::class);
        $settings->method('getIsPublished')->willReturn($published);
        $integration = $this->createMock(AbstractIntegration::class);
        $integration->method('getIntegrationSettings')->willReturn($settings);
        $helper = $this->createMock(IntegrationHelper::class);
        $helper->method('getIntegrationObject')->with('MauticMcp')->willReturn($integration);

        return new OAuthMetadata($params, $helper);
    }

    public function testDocumentsPointToTheInstanceAndMauticOAuthEndpoints(): void
    {
        $m = $this->metadata('https://mautic.example.com/');

        self::assertSame('https://mautic.example.com/api/mcp', $m->protectedResource()['resource']);
        self::assertSame(['https://mautic.example.com'], $m->protectedResource()['authorization_servers']);
        $as = $m->authorizationServer();
        self::assertSame('https://mautic.example.com', $as['issuer']);
        self::assertSame('https://mautic.example.com/oauth/v2/authorize', $as['authorization_endpoint']);
        self::assertSame('https://mautic.example.com/oauth/v2/token', $as['token_endpoint']);
        self::assertSame('https://mautic.example.com/.well-known/oauth-protected-resource/api/mcp', $m->getProtectedResourceMetadataUrl());
    }

    public function testAuthorizationServerAdvertisesS256(): void
    {
        $as = $this->metadata('https://mautic.example.com')->authorizationServer();

        self::assertSame(['S256'], $as['code_challenge_methods_supported']);
    }

    public function testRegistrationEndpointIsAdvertisedAuthCodeOnlyAndNoSecretInAnyDocument(): void
    {
        $m  = $this->metadata('https://mautic.example.com');
        $as = $m->authorizationServer();

        self::assertSame('https://mautic.example.com/oauth/mcp/register', $as['registration_endpoint']);
        self::assertSame(['authorization_code', 'refresh_token'], $as['grant_types_supported']);
        self::assertArrayNotHasKey('registration_endpoint', $m->protectedResource());
        self::assertStringNotContainsString('"secret', strtolower((string) json_encode([$m->protectedResource(), $m->authorizationServer()])));
    }

    public function testPublishedFollowsTheIntegration(): void
    {
        self::assertTrue($this->metadata('https://m.test', true)->isPublished());
        self::assertFalse($this->metadata('https://m.test', false)->isPublished());
    }
}
