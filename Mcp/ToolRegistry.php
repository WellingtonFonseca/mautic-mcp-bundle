<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp;

use MauticPlugin\MauticMcpBundle\Mcp\Tool\ToolInterface;

class ToolRegistry
{
    /**
     * @var array<string, ToolInterface>
     */
    private array $tools = [];

    /**
     * @param iterable<ToolInterface> $tools
     */
    public function __construct(iterable $tools)
    {
        foreach ($tools as $tool) {
            if (isset($this->tools[$tool->name()])) {
                throw new \InvalidArgumentException(sprintf('Duplicate MCP tool name "%s".', $tool->name()));
            }
            $this->tools[$tool->name()] = $tool;
        }
    }

    public function get(string $name): ?ToolInterface
    {
        return $this->tools[$name] ?? null;
    }

    /**
     * @return array<int, ToolInterface>
     */
    public function all(): array
    {
        return array_values($this->tools);
    }
}
