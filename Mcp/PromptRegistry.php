<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp;

use MauticPlugin\MauticMcpBundle\Mcp\Prompt\PromptInterface;

class PromptRegistry
{
    /**
     * @var array<string, PromptInterface>
     */
    private array $prompts = [];

    /**
     * @param iterable<PromptInterface> $prompts
     */
    public function __construct(iterable $prompts)
    {
        foreach ($prompts as $prompt) {
            if (isset($this->prompts[$prompt->name()])) {
                throw new \InvalidArgumentException(sprintf('Duplicate MCP prompt name "%s".', $prompt->name()));
            }
            $this->prompts[$prompt->name()] = $prompt;
        }
        ksort($this->prompts);
    }

    public function get(string $name): ?PromptInterface
    {
        return $this->prompts[$name] ?? null;
    }

    /**
     * @return array<int, PromptInterface>
     */
    public function all(): array
    {
        return array_values($this->prompts);
    }
}
