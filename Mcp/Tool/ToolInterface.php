<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool;

interface ToolInterface
{
    public function name(): string;

    public function description(): string;

    /**
     * @return array<string, mixed> JSON Schema
     */
    public function inputSchema(): array;

    /**
     * @return array<string, mixed> JSON Schema
     */
    public function outputSchema(): array;

    /**
     * @param array<string, mixed> $args
     *
     * @return array<string, mixed> MCP tool result (content, structuredContent, isError)
     */
    public function call(array $args): array;
}
