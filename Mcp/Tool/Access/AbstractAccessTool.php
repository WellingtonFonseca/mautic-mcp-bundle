<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Access;

use MauticPlugin\MauticMcpBundle\Mcp\Tool\AnnotatedToolInterface;

/**
 * Shared output helpers of the read-only access tools (roles, permissions, users).
 */
abstract class AbstractAccessTool implements AnnotatedToolInterface
{
    public function annotations(): array
    {
        return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true];
    }

    public function outputSchema(): array
    {
        return ['type' => 'object'];
    }

    /**
     * @param array<string, mixed> $content
     *
     * @return array<string, mixed>
     */
    protected function ok(array $content): array
    {
        return [
            'isError'           => false,
            'structuredContent' => $content,
            'content'           => [['type' => 'text', 'text' => json_encode($content, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_PARTIAL_OUTPUT_ON_ERROR)]],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function error(string $message): array
    {
        return ['isError' => true, 'content' => [['type' => 'text', 'text' => $message]]];
    }

    /**
     * @param array<string, mixed> $args
     * @param string[]             $allowed
     */
    protected function unknownArgs(array $args, array $allowed): ?string
    {
        $unknown = array_diff(array_keys($args), $allowed);

        return [] === $unknown ? null : 'Unknown argument: '.implode(', ', $unknown).'.';
    }
}
