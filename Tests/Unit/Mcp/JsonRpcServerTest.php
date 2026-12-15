<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Mcp;

use MauticPlugin\MauticMcpBundle\Mcp\JsonRpcServer;
use MauticPlugin\MauticMcpBundle\Mcp\ToolRegistry;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\AnnotatedToolInterface;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\ToolInterface;
use MauticPlugin\MauticMcpBundle\Service\Confirmation\ConfirmationService;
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

        return new JsonRpcServer($registry, '1.0.0');
    }

    public function testConstructorAcceptsToolRegistryAndVersion(): void
    {
        $registry = new ToolRegistry([]);
        $server = new JsonRpcServer($registry, '1.0.0');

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
        $result = (new JsonRpcServer($registry, '1.0.0'))->handle(json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list']));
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

    /**
     * @param array<string, mixed> $result
     * @param array<string, mixed> $schema
     */
    private function createWriteTool(array $result, bool $readOnly = false, bool $withDryRun = true): ToolInterface
    {
        $schema = ['type' => 'object', 'properties' => $withDryRun ? ['dryRun' => ['type' => 'boolean']] : []];

        return new class($result, $readOnly, $schema) implements AnnotatedToolInterface {
            public function __construct(private array $result, private bool $readOnly, private array $schema) {}

            public function name(): string
            {
                return 'write_tool';
            }

            public function description(): string
            {
                return 'write';
            }

            public function inputSchema(): array
            {
                return $this->schema;
            }

            public function outputSchema(): array
            {
                return ['type' => 'object'];
            }

            public function call(array $args): array
            {
                return $this->result;
            }

            public function annotations(): array
            {
                return ['readOnlyHint' => $this->readOnly];
            }
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function callWith(ToolInterface $tool, ?ConfirmationService $service, array $args): array
    {
        $server = new JsonRpcServer(new ToolRegistry([$tool]), '1.0.0', $service);

        return $server->handle(json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'write_tool', 'arguments' => $args]]));
    }

    /**
     * @return array<string, mixed>
     */
    private function okResult(): array
    {
        return ['structuredContent' => ['changed' => 2], 'content' => [['type' => 'text', 'text' => '{"changed":2}']]];
    }

    private function serviceExpecting(int $times): ConfirmationService
    {
        $service = $this->getMockBuilder(ConfirmationService::class)->disableOriginalConstructor()->onlyMethods(['issue'])->getMock();
        $service->expects($this->exactly($times))->method('issue')
            ->with('write_tool', ['name' => 'x'], ['changed' => 2], ConfirmationService::CHANNEL_MCP)
            ->willReturn(['key' => '11111111-2222-4333-8444-555555555555', 'expiresAt' => '2030-01-01T00:00:00+00:00']);

        return $service;
    }

    public function testWriteToolDryRunGetsConfirmationBlock(): void
    {
        foreach ([['name' => 'x', 'dryRun' => true], ['name' => 'x']] as $args) {
            $result = $this->callWith($this->createWriteTool($this->okResult()), $this->serviceExpecting(1), $args)['result'];
            $block  = $result['structuredContent']['confirmation'];
            $this->assertSame('11111111-2222-4333-8444-555555555555', $block['key']);
            $this->assertSame('2030-01-01T00:00:00+00:00', $block['expiresAt']);
            $this->assertStringContainsString('confirm_action', $block['howTo']);
            $this->assertStringContainsString($block['key'], $block['howTo']);
            $this->assertSame(2, $result['structuredContent']['changed']);
            $this->assertStringContainsString($block['key'], $result['content'][0]['text']);
        }
    }

    public function testDryRunFalseResultIsUnchanged(): void
    {
        $result = $this->callWith($this->createWriteTool($this->okResult()), $this->serviceExpecting(0), ['name' => 'x', 'dryRun' => false]);

        $this->assertSame($this->okResult(), $result['result']);
    }

    public function testErrorResultIsUnchanged(): void
    {
        $error = ['isError' => true, 'structuredContent' => ['changed' => 2], 'content' => [['type' => 'text', 'text' => 'boom']]];

        $result = $this->callWith($this->createWriteTool($error), $this->serviceExpecting(0), ['name' => 'x', 'dryRun' => true]);

        $this->assertSame($error, $result['result']);
    }

    public function testReadOnlyToolAndToolWithoutDryRunAreUnchanged(): void
    {
        $readOnly = $this->callWith($this->createWriteTool($this->okResult(), true), $this->serviceExpecting(0), ['name' => 'x', 'dryRun' => true]);
        $noDryRun = $this->callWith($this->createWriteTool($this->okResult(), false, false), $this->serviceExpecting(0), ['name' => 'x']);

        $this->assertSame($this->okResult(), $readOnly['result']);
        $this->assertSame($this->okResult(), $noDryRun['result']);
    }

    public function testNullServiceAddsNoConfirmationBlock(): void
    {
        $result = $this->callWith($this->createWriteTool($this->okResult()), null, ['name' => 'x', 'dryRun' => true]);

        $this->assertSame($this->okResult(), $result['result']);
    }

    public function testPromptsAreNotAdvertisedNorServed(): void
    {
        $server = $this->createServer();
        $init = $server->handle(json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-06-18']]));
        $this->assertArrayNotHasKey('prompts', (array) $init['result']['capabilities']);

        foreach (['prompts/list', 'prompts/get'] as $method) {
            $res = $server->handle(json_encode(['jsonrpc' => '2.0', 'id' => 2, 'method' => $method]));
            $this->assertSame(-32601, $res['error']['code'], $method);
        }
    }

    public function testGetRecipeToolIsGone(): void
    {
        $res = $this->createServer()->handle(json_encode(['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => ['name' => 'get_recipe', 'arguments' => []]]));
        $this->assertArrayHasKey('error', $res);
    }
}
