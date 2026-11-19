<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Mcp;

use MauticPlugin\MauticMcpBundle\Mcp\ToolRegistry;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\ToolInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('area:mcp')]
#[Group('risk:INFRA')]
class ToolRegistryTest extends TestCase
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
                return [];
            }

            public function outputSchema(): array
            {
                return [];
            }

            public function call(array $args): array
            {
                return [];
            }
        };
    }

    public function testConstructorAcceptsIterableOfTools(): void
    {
        $tools = [
            $this->createDummyTool('tool1'),
            $this->createDummyTool('tool2'),
        ];

        $registry = new ToolRegistry($tools);

        $this->assertInstanceOf(ToolRegistry::class, $registry);
    }

    public function testGetReturnsToolByName(): void
    {
        $tool1 = $this->createDummyTool('search');
        $tool2 = $this->createDummyTool('list');
        $registry = new ToolRegistry([$tool1, $tool2]);

        $result = $registry->get('search');

        $this->assertSame($tool1, $result);
    }

    public function testGetReturnsNullForUnknownName(): void
    {
        $registry = new ToolRegistry([$this->createDummyTool('search')]);

        $result = $registry->get('unknown');

        $this->assertNull($result);
    }

    public function testAllReturnsArrayOfAllTools(): void
    {
        $tool1 = $this->createDummyTool('search');
        $tool2 = $this->createDummyTool('list');
        $registry = new ToolRegistry([$tool1, $tool2]);

        $result = $registry->all();

        $this->assertIsArray($result);
        $this->assertCount(2, $result);
        $this->assertContains($tool1, $result);
        $this->assertContains($tool2, $result);
    }

    public function testConstructorThrowsExceptionForDuplicateToolName(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ToolRegistry([
            $this->createDummyTool('search'),
            $this->createDummyTool('search'),
        ]);
    }

    public function testEmptyRegistryReturnsEmptyArray(): void
    {
        $registry = new ToolRegistry([]);

        $this->assertSame([], $registry->all());
    }

    public function testEmptyRegistryGetReturnsNull(): void
    {
        $registry = new ToolRegistry([]);

        $this->assertNull($registry->get('search'));
    }
}
