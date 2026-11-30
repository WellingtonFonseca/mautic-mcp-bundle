<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Shortcut;

/**
 * Shared by the shortcut tools: they hold no query of their own, they call basic tools and join the results.
 */
trait ShortcutTrait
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
     * @param array<string, mixed> $args
     * @param string[]             $allowed
     *
     * @return array<string, mixed>|null isError result, or null when all arguments are known
     */
    private function unknown(array $args, array $allowed): ?array
    {
        $unknown = array_diff(array_keys($args), $allowed);

        return [] === $unknown ? null : ['isError' => true, 'content' => [['type' => 'text', 'text' => 'Unknown argument: '.implode(', ', $unknown).'.']]];
    }

    /**
     * The first failed basic result is returned as is; otherwise their structured contents are put under their keys.
     *
     * @param array<string, array<string, mixed>> $results basic tool results by key
     * @param array<string, mixed>                $extra   more keys of the answer
     *
     * @return array<string, mixed>
     */
    private function join(array $results, array $extra): array
    {
        $content = [];
        foreach ($results as $key => $result) {
            if ($result['isError']) {
                return $result;
            }
            $content[$key] = $result['structuredContent'];
        }
        $content += $extra;

        return [
            'isError'           => false,
            'structuredContent' => $content,
            'content'           => [['type' => 'text', 'text' => json_encode($content, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR)]],
        ];
    }
}
