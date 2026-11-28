<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Mcp;

use MauticPlugin\MauticMcpBundle\Mcp\JsonRpcServer;
use MauticPlugin\MauticMcpBundle\Mcp\PromptRegistry;
use MauticPlugin\MauticMcpBundle\Mcp\ToolRegistry;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\AnnotatedToolInterface;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\ToolInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('area:mcp')]
#[Group('risk:INFRA')]
class JsonRpcServerTest extends TestCase
{
    private function createDummyTool(string $name): ToolInterface
    {
        return new class($name) implements ToolInterface {
            public function __construct(private string $name) {}

            public function name(): string
            {
                return $this->name;
            }

            public function description(): string
            {
                return "Dummy tool: {$this->name}";
            }

            public function inputSchema(): array
            {
                return ['type' => 'object'];
            }

            public function outputSchema(): array
            {
                return ['type' => 'object'];
            }

            public function call(array $args): array
            {
                return ['result' => 'dummy'];
            }
        };
    }

    private function createServer(): JsonRpcServer
    {
        $registry = new ToolRegistry([$this->createDummyTool('search_contacts')]);

        return new JsonRpcServer($registry, new PromptRegistry([]), '1.0.0');
    }

    public function testConstructorAcceptsToolRegistryAndVersion(): void
    {
        $registry = new ToolRegistry([]);
        $server = new JsonRpcServer($registry, new PromptRegistry([]), '1.0.0');

        $this->assertInstanceOf(JsonRpcServer::class, $server);
    }

    public function testInitializeEchosSupportedProtocolVersionWithCapabilities(): void
    {
        $server = $this->createServer();
        $body = json_encode([
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'initialize',
            'params' => ['protocolVersion' => '2025-06-18'],
        ]);

        $result = $server->handle($body);

        $this->assertIsArray($result);
        $this->assertSame('2.0', $result['jsonrpc']);
        $this->assertSame(1, $result['id']);
        $this->assertArrayHasKey('result', $result);
        $this->assertSame('2025-06-18', $result['result']['protocolVersion']);
        $this->assertArrayHasKey('capabilities', $result['result']);
        $this->assertArrayHasKey('tools', $result['result']['capabilities']);
        $this->assertArrayHasKey('serverInfo', $result['result']);
        $this->assertSame('mautic-mcp', $result['result']['serverInfo']['name']);
        $this->assertSame('1.0.0', $result['result']['serverInfo']['version']);
    }

    public function testInitializeDefaultsToProtocolVersion(): void
    {
        $server = $this->createServer();
        $body = json_encode([
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'initialize',
            'params' => [],
        ]);

        $result = $server->handle($body);

        $this->assertSame('2025-06-18', $result['result']['protocolVersion']);
    }

    public function testPingReturnsEmptyResult(): void
    {
        $server = $this->createServer();
        $body = json_encode([
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'ping',
        ]);

        $result = $server->handle($body);

        $this->assertIsArray($result);
        $this->assertSame('2.0', $result['jsonrpc']);
        $this->assertSame(1, $result['id']);
        $this->assertArrayHasKey('result', $result);
        $this->assertSame([], $result['result']);
    }

    public function testToolsListReturnsAllTools(): void
    {
        $server = $this->createServer();
        $body = json_encode([
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/list',
        ]);

        $result = $server->handle($body);

        $this->assertIsArray($result);
        $this->assertSame('2.0', $result['jsonrpc']);
        $this->assertArrayHasKey('result', $result);
        $this->assertArrayHasKey('tools', $result['result']);
        $this->assertIsArray($result['result']['tools']);
        $this->assertCount(1, $result['result']['tools']);
        $this->assertSame('search_contacts', $result['result']['tools'][0]['name']);
        $this->assertArrayHasKey('description', $result['result']['tools'][0]);
        $this->assertArrayHasKey('inputSchema', $result['result']['tools'][0]);
        $this->assertArrayHasKey('outputSchema', $result['result']['tools'][0]);
    }

    public function testToolsCallInvokesToolAndReturnsResult(): void
    {
        $server = $this->createServer();
        $body = json_encode([
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => ['name' => 'search_contacts', 'arguments' => ['query' => 'test']],
        ]);

        $result = $server->handle($body);

        $this->assertIsArray($result);
        $this->assertSame('2.0', $result['jsonrpc']);
        $this->assertArrayHasKey('result', $result);
        $this->assertSame(['result' => 'dummy'], $result['result']);
    }

    public function testUnknownMethodReturnsMethodNotFoundError(): void
    {
        $server = $this->createServer();
        $body = json_encode([
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'unknown_method',
        ]);

        $result = $server->handle($body);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('error', $result);
        $this->assertSame(-32601, $result['error']['code']);
    }

    public function testInvalidJsonReturnsParseError(): void
    {
        $server = $this->createServer();
        $body = 'invalid json {';

        $result = $server->handle($body);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('error', $result);
        $this->assertSame(-32700, $result['error']['code']);
    }

    public function testMissingJsonRpcFieldReturnsInvalidRequestError(): void
    {
        $server = $this->createServer();
        $body = json_encode([
            'id' => 1,
            'method' => 'ping',
        ]);

        $result = $server->handle($body);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('error', $result);
        $this->assertSame(-32600, $result['error']['code']);
    }

    public function testBatchRequestReturnsInvalidRequestError(): void
    {
        $server = $this->createServer();
        $body = json_encode([
            ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'],
            ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'ping'],
        ]);

        $result = $server->handle($body);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('error', $result);
        $this->assertSame(-32600, $result['error']['code']);
    }

    public function testNotificationsInitializedReturnsNull(): void
    {
        $server = $this->createServer();
        $body = json_encode([
            'jsonrpc' => '2.0',
            'method' => 'notifications/initialized',
        ]);

        $result = $server->handle($body);

        $this->assertNull($result);
    }

    public function testToolsCallNonExistentToolReturnsInvalidParamsError(): void
    {
        $server = $this->createServer();
        $body = json_encode([
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => ['name' => 'non_existent_tool', 'arguments' => []],
        ]);

        $result = $server->handle($body);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('error', $result);
        $this->assertSame(-32602, $result['error']['code']);
    }

    /**
     * @param array<string, bool> $annotations
     */
    private function createAnnotatedTool(string $name, array $annotations): ToolInterface
    {
        return new class($name, $annotations) implements AnnotatedToolInterface {
            public function __construct(private string $name, private array $annotations) {}

            public function name(): string
            {
                return $this->name;
            }

            public function description(): string
            {
                return "Annotated tool: {$this->name}";
            }

            public function inputSchema(): array
            {
                return ['type' => 'object'];
            }

            public function outputSchema(): array
            {
                return ['type' => 'object'];
            }

            public function call(array $args): array
            {
                return [];
            }

            public function annotations(): array
            {
                return $this->annotations;
            }
        };
    }

    /**
     * @return array<string, array<string, mixed>> tools of tools/list keyed by name
     */
    private function listTools(ToolRegistry $registry): array
    {
        $result = (new JsonRpcServer($registry, new PromptRegistry([]), '1.0.0'))->handle(json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list']));
        $byName = [];
        foreach ($result['result']['tools'] as $tool) {
            $byName[$tool['name']] = $tool;
        }

        return $byName;
    }

    public function testToolsListEmitsAnnotationsOnlyForAnnotatedTools(): void
    {
        $tools = $this->listTools(new ToolRegistry([
            $this->createAnnotatedTool('search_contacts', ['readOnlyHint' => true]),
            $this->createDummyTool('plain_tool'),
        ]));

        $this->assertSame(['readOnlyHint' => true], $tools['search_contacts']['annotations']);
        $this->assertArrayNotHasKey('annotations', $tools['plain_tool']);
    }

    public function testToolsListOmitsAnnotationsKeyWhenToolDeclaresNone(): void
    {
        $tools = $this->listTools(new ToolRegistry([$this->createAnnotatedTool('empty_annotations', [])]));

        $this->assertArrayNotHasKey('annotations', $tools['empty_annotations']);
    }
}
