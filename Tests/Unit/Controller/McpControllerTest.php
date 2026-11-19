<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Controller;

use MauticPlugin\MauticMcpBundle\Controller\McpController;
use MauticPlugin\MauticMcpBundle\Mcp\JsonRpcServer;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use PHPUnit\Framework\MockObject\MockObject;

#[Group('area:mcp')]
#[Group('risk:INFRA')]
class McpControllerTest extends TestCase
{
    private McpController $controller;
    private JsonRpcServer&MockObject $jsonRpcServer;

    protected function setUp(): void
    {
        $this->jsonRpcServer = $this->createMock(JsonRpcServer::class);
        $this->controller = new McpController($this->jsonRpcServer);
    }

    public function testEndpointActionWithValidPostRequestReturns200(): void
    {
        $request = Request::create(
            '/api/mcp',
            'POST',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode([
                'jsonrpc' => '2.0',
                'id' => 1,
                'method' => 'initialize',
                'params' => [],
            ])
        );

        $this->jsonRpcServer->expects($this->once())
            ->method('handle')
            ->willReturn([
                'jsonrpc' => '2.0',
                'id' => 1,
                'result' => [],
            ]);

        $response = $this->controller->endpointAction($request);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('application/json', $response->headers->get('Content-Type'));
    }

    public function testEndpointActionWithNotificationReturns202(): void
    {
        $request = Request::create(
            '/api/mcp',
            'POST',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode([
                'jsonrpc' => '2.0',
                'method' => 'notifications/initialized',
            ])
        );

        $this->jsonRpcServer->expects($this->once())
            ->method('handle')
            ->willReturn(null);

        $response = $this->controller->endpointAction($request);

        $this->assertSame(202, $response->getStatusCode());
        $this->assertEmpty($response->getContent());
    }

    public function testEndpointActionWithEmptyBodyReturns200WithParseError(): void
    {
        $request = Request::create(
            '/api/mcp',
            'POST',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            ''
        );

        $response = $this->controller->endpointAction($request);

        $this->assertSame(200, $response->getStatusCode());
        $content = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('error', $content);
        $this->assertSame(-32700, $content['error']['code']);
    }

    public function testEndpointActionWithGetRequestReturns405(): void
    {
        $request = Request::create('/api/mcp', 'GET');

        $response = $this->controller->endpointAction($request);

        $this->assertSame(405, $response->getStatusCode());
        $this->assertStringContainsString('POST', $response->headers->get('Allow'));
    }

    public function testEndpointActionWithDeleteRequestReturns405(): void
    {
        $request = Request::create('/api/mcp', 'DELETE');

        $response = $this->controller->endpointAction($request);

        $this->assertSame(405, $response->getStatusCode());
        $this->assertStringContainsString('POST', $response->headers->get('Allow'));
    }

    public function testEndpointActionWithInvalidJsonReturns200WithParseError(): void
    {
        $request = Request::create(
            '/api/mcp',
            'POST',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            'invalid json {'
        );

        $response = $this->controller->endpointAction($request);

        $this->assertSame(200, $response->getStatusCode());
        $content = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('error', $content);
        $this->assertSame(-32700, $content['error']['code']);
    }

    public function testEndpointActionReturnsJsonContentType(): void
    {
        $request = Request::create(
            '/api/mcp',
            'POST',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode([
                'jsonrpc' => '2.0',
                'id' => 1,
                'method' => 'ping',
            ])
        );

        $this->jsonRpcServer->expects($this->once())
            ->method('handle')
            ->willReturn(['jsonrpc' => '2.0', 'id' => 1, 'result' => []]);

        $response = $this->controller->endpointAction($request);

        $this->assertStringContainsString('application/json', $response->headers->get('Content-Type'));
    }
}
