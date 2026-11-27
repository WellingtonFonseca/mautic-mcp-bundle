<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Controller;

use MauticPlugin\MauticMcpBundle\Controller\OAuthMetadataController;
use MauticPlugin\MauticMcpBundle\Service\OAuthMetadata;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('area:mcp')]
#[Group('risk:FLUXO')]
class OAuthMetadataControllerTest extends TestCase
{
    private function controller(bool $published): OAuthMetadataController
    {
        $metadata = $this->createMock(OAuthMetadata::class);
        $metadata->method('isPublished')->willReturn($published);
        $metadata->method('protectedResource')->willReturn(['resource' => 'https://m.test/api/mcp']);
        $metadata->method('authorizationServer')->willReturn(['token_endpoint' => 'https://m.test/oauth/v2/token']);

        return new OAuthMetadataController($metadata);
    }

    public function testPublishedServesUnescapedJson(): void
    {
        $r = $this->controller(true)->protectedResourceAction();
        self::assertSame(200, $r->getStatusCode());
        self::assertStringContainsString('https://m.test/api/mcp', (string) $r->getContent());
        self::assertSame(200, $this->controller(true)->authorizationServerAction()->getStatusCode());
    }

    public function testUnpublishedIs404ForBothDocuments(): void
    {
        $c = $this->controller(false);
        self::assertSame(404, $c->protectedResourceAction()->getStatusCode());
        self::assertSame(404, $c->authorizationServerAction()->getStatusCode());
        self::assertSame('', $c->authorizationServerAction()->getContent());
    }
}
