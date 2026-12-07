<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Field;

use MauticPlugin\MauticMcpBundle\Exception\FieldQueryException;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\AnnotatedToolInterface;
use MauticPlugin\MauticMcpBundle\Service\Field\FieldReader;

/**
 * Shared base of the read-only custom-field tools: unknown-argument check and FieldReader errors turned into isError results.
 * The permission check (lead:fields:view) is in FieldReader.
 */
abstract class AbstractFieldTool implements AnnotatedToolInterface
{
    public function __construct(protected FieldReader $reader)
    {
    }

    public function annotations(): array
    {
        return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true];
    }

    public function outputSchema(): array
    {
        return ['type' => 'object'];
    }

    /**
     * @return string[] argument names this tool accepts
     */
    abstract protected function allowed(): array;

    /**
     * @param array<string, mixed> $args
     *
     * @return array<string, mixed>
     */
    abstract protected function run(array $args): array;

    public function call(array $args): array
    {
        $unknown = array_diff(array_keys($args), $this->allowed());
        if ([] !== $unknown) {
            return $this->error('Unknown argument: '.implode(', ', $unknown).'.');
        }

        try {
            $content = $this->run($args);
        } catch (FieldQueryException $e) {
            return $this->error($e->getMessage());
        }

        return [
            'isError'           => false,
            'structuredContent' => $content,
            'content'           => [['type' => 'text', 'text' => json_encode($content, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR)]],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function error(string $message): array
    {
        return ['isError' => true, 'content' => [['type' => 'text', 'text' => $message]]];
    }
}
