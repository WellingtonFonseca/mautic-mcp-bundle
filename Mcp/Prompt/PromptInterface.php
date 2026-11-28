<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Prompt;

/**
 * A cookbook recipe (MCP prompt): static text an AI client reads and follows with the existing tools. Tagged `mautic_mcp.prompt`.
 */
interface PromptInterface
{
    public function name(): string;

    public function title(): string;

    public function description(): string;

    /**
     * The recipe body (Markdown).
     */
    public function text(): string;
}
