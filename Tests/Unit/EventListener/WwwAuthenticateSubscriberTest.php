<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\EventListener;

use MauticPlugin\MauticMcpBundle\EventListener\WwwAuthenticateSubscriber;
use MauticPlugin\MauticMcpBundle\Service\OAuthMetadata;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

#[Group('area:mcp')]
#[Group('risk:FLUXO')]
class WwwAuthenticateSubscriberTest extends TestCase
{
    private function header(string $path, int $status, bool $published = true, int $type = HttpKernelInterface::MAIN_REQUEST): ?string
    {
        $metadata = $this->createMock(OAuthMetadata::class);
        $metadata->method('isPublished')->willReturn($published);
        $metadata->method('getProtectedResourceMetadataUrl')->willReturn('https://m.test/.well-known/oauth-protected-resource/api/mcp');

        $response = new Response('', $status);
        $event    = new ResponseEvent($this->createMock(HttpKernelInterface::class), Request::create($path), $type, $response);
        (new WwwAuthenticateSubscriber($metadata))->onResponse($event);

        return $response->headers->get('WWW-Authenticate');
    }

    public function testMcpUnauthorizedPointsToTheMetadata(): void
    {
        self::assertSame('Bearer resource_metadata="https://m.test/.well-known/oauth-protected-resource/api/mcp"', $this->header('/api/mcp', 401));
        self::assertNotNull($this->header('/api/mcp/', 401));
    }

    /**
     * @return iterable<string, array{string, int, bool, int}>
     */
    public static function untouchedProvider(): iterable
    {
        yield 'other api route'  => ['/api/contacts', 401, true, HttpKernelInterface::MAIN_REQUEST];
        yield 'mcp authorized'   => ['/api/mcp', 200, true, HttpKernelInterface::MAIN_REQUEST];
        yield 'mcp forbidden'    => ['/api/mcp', 403, true, HttpKernelInterface::MAIN_REQUEST];
        yield 'unpublished'      => ['/api/mcp', 401, false, HttpKernelInterface::MAIN_REQUEST];
        yield 'sub request'      => ['/api/mcp', 401, true, HttpKernelInterface::SUB_REQUEST];
        yield 'prefix lookalike' => ['/api/mcp-other', 401, true, HttpKernelInterface::MAIN_REQUEST];
    }

    #[DataProvider('untouchedProvider')]
    public function testLeavesTheResponseAlone(string $path, int $status, bool $published, int $type): void
    {
        self::assertNull($this->header($path, $status, $published, $type));
    }
}
