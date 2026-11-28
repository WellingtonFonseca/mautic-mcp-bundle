<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Mcp;

use MauticPlugin\MauticMcpBundle\Mcp\JsonRpcServer;
use MauticPlugin\MauticMcpBundle\Mcp\Prompt\MarkdownPrompt;
use MauticPlugin\MauticMcpBundle\Mcp\PromptRegistry;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\GetRecipeTool;
use MauticPlugin\MauticMcpBundle\Mcp\ToolRegistry;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('area:mcp')]
#[Group('risk:INFRA')]
class PromptCookbookTest extends TestCase
{
    /** @var string[] */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
    }

    private function recipe(string $name, string $body = "Step 1: call a tool.\n"): string
    {
        $file = tempnam(sys_get_temp_dir(), 'prompt-cookbook-test-');
        file_put_contents($file, "---\nname: $name\ntitle: Title of $name\ndescription: Desc of $name\n---\n\n$body");

        return $this->files[] = $file;
    }

    private function server(string ...$names): JsonRpcServer
    {
        $registry = new PromptRegistry(array_map(fn ($n) => new MarkdownPrompt($this->recipe($n)), $names));

        return new JsonRpcServer(new ToolRegistry([new GetRecipeTool($registry)]), $registry, '1.0.0');
    }

    /** @return array<string, mixed> */
    private function rpc(JsonRpcServer $server, string $method, array $params = []): array
    {
        return $server->handle(json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params]));
    }

    public function testInitializeAdvertisesPrompts(): void
    {
        $result = $this->rpc($this->server('b'), 'initialize');

        $this->assertArrayHasKey('prompts', $result['result']['capabilities']);
        $this->assertArrayHasKey('tools', $result['result']['capabilities']);
    }

    public function testPromptsListReturnsRecipesSortedByName(): void
    {
        $result = $this->rpc($this->server('zeta', 'alpha'), 'prompts/list');

        $this->assertSame(['alpha', 'zeta'], array_column($result['result']['prompts'], 'name'));
        $this->assertSame('Title of alpha', $result['result']['prompts'][0]['title']);
        $this->assertSame('Desc of alpha', $result['result']['prompts'][0]['description']);
    }

    public function testPromptsListIsEmptyWithoutRecipes(): void
    {
        $this->assertSame([], $this->rpc($this->server(), 'prompts/list')['result']['prompts']);
    }

    public function testPromptsGetReturnsRecipeTextAsUserMessage(): void
    {
        $result = $this->rpc($this->server('alpha'), 'prompts/get', ['name' => 'alpha']);

        $message = $result['result']['messages'][0];
        $this->assertSame('user', $message['role']);
        $this->assertSame('text', $message['content']['type']);
        $this->assertSame("Step 1: call a tool.\n", $message['content']['text']);
        $this->assertSame('Desc of alpha', $result['result']['description']);
    }

    public function testPromptsGetUnknownOrMalformedNameIsInvalidParams(): void
    {
        $server = $this->server('alpha');

        $this->assertSame(-32602, $this->rpc($server, 'prompts/get', ['name' => 'nope'])['error']['code']);
        $this->assertSame(-32602, $this->rpc($server, 'prompts/get', ['name' => ['alpha']])['error']['code']);
        $this->assertSame(-32602, $this->rpc($server, 'prompts/get')['error']['code']);
    }

    public function testCookbookRecipesToolListsAndOpens(): void
    {
        $server = $this->server('alpha', 'beta');

        $list = $this->rpc($server, 'tools/call', ['name' => 'cookbook_recipes', 'arguments' => []])['result'];
        $this->assertFalse($list['isError']);
        $this->assertSame(['alpha', 'beta'], array_column($list['structuredContent']['recipes'], 'name'));

        $open = $this->rpc($server, 'tools/call', ['name' => 'cookbook_recipes', 'arguments' => ['name' => 'beta']])['result'];
        $this->assertFalse($open['isError']);
        $this->assertSame('beta', $open['structuredContent']['recipe']['name']);
        $this->assertSame("Step 1: call a tool.\n", $open['structuredContent']['recipe']['text']);
    }

    public function testCookbookRecipesToolRejectsUnknownRecipeAndArguments(): void
    {
        $server = $this->server('alpha');

        $this->assertTrue($this->rpc($server, 'tools/call', ['name' => 'cookbook_recipes', 'arguments' => ['name' => 'nope']])['result']['isError']);
        $this->assertTrue($this->rpc($server, 'tools/call', ['name' => 'cookbook_recipes', 'arguments' => ['name' => 7]])['result']['isError']);
        $this->assertTrue($this->rpc($server, 'tools/call', ['name' => 'cookbook_recipes', 'arguments' => ['other' => 'x']])['result']['isError']);
    }

    public function testCookbookRecipesToolIsReadOnlyInToolsList(): void
    {
        $tools = $this->rpc($this->server('alpha'), 'tools/list')['result']['tools'];

        $this->assertSame('cookbook_recipes', $tools[0]['name']);
        $this->assertSame(['readOnlyHint' => true], $tools[0]['annotations']);
    }

    public function testRegistryRejectsDuplicateNames(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PromptRegistry([new MarkdownPrompt($this->recipe('dup')), new MarkdownPrompt($this->recipe('dup'))]);
    }

    public function testMarkdownPromptRejectsMissingFileAndIncompleteFrontMatter(): void
    {
        $bad = tempnam(sys_get_temp_dir(), 'prompt-cookbook-test-');
        $this->files[] = $bad;
        file_put_contents($bad, "---\nname: x\ntitle: T\n---\nbody");

        foreach ([$bad, '/nonexistent/recipe.md'] as $file) {
            try {
                new MarkdownPrompt($file);
                $this->fail('Expected InvalidArgumentException for '.$file);
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
