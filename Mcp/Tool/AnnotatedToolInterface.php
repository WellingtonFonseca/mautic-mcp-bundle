<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool;

/**
 * Optional contract: a tool that declares MCP annotations (tools/list "annotations").
 */
interface AnnotatedToolInterface extends ToolInterface
{
    /**
     * Allowed keys: readOnlyHint, destructiveHint, idempotentHint, openWorldHint (bool).
     *
     * @return array<string, bool>
     */
    public function annotations(): array;
}
