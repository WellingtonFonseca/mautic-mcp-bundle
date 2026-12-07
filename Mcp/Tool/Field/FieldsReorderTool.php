<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Field;

use MauticPlugin\MauticMcpBundle\Exception\FieldQueryException;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\AnnotatedToolInterface;
use MauticPlugin\MauticMcpBundle\Service\Field\FieldEditor;

class FieldsReorderTool implements AnnotatedToolInterface
{
    public function __construct(private FieldEditor $editor)
    {
    }

    public function name(): string
    {
        return 'fields_reorder';
    }

    public function description(): string
    {
        return 'WRITES (changes data, not destructive): reorders existing custom fields of the contact or company object (POST /api/mcp/fields/{object}/reorder). aliases is the wanted order of the LISTED fields: they swap among the order slots they hold now; fields not listed never move. Report: order{from[],to[]} (each {alias,order}), unchanged. It changes only the display order: no value, label or definition changes, nothing is deleted. dryRun is true by default: it saves nothing and returns the report with a "confirmation" key; confirm_action applies it. Needs lead:fields:full (checked first).';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'object'  => ['type' => 'string', 'enum' => ['contact', 'company'], 'description' => 'Which object the fields belong to.'],
                'aliases' => ['type' => 'array', 'items' => ['type' => 'string'], 'minItems' => 2, 'maxItems' => \MauticPlugin\MauticMcpBundle\Service\Field\FieldWriter::MAX_FIELDS, 'description' => 'Aliases in the wanted order (no repeats).'],
                'dryRun'  => ['type' => 'boolean', 'default' => true, 'description' => 'Default true: only reports the new order, with a "confirmation" key (valid 7 days): confirm_action with that key and "sim" applies it. false reorders directly, without a key.'],
            ],
            'required'             => ['object', 'aliases'],
            'additionalProperties' => false,
        ];
    }

    public function outputSchema(): array
    {
        return ['type' => 'object'];
    }

    public function annotations(): array
    {
        return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true];
    }

    public function call(array $args): array
    {
        $unknown = array_diff(array_keys($args), ['object', 'aliases', 'dryRun']);
        if ([] !== $unknown) {
            return $this->error('Unknown argument: '.implode(', ', $unknown).'.');
        }
        $dryRun = $args['dryRun'] ?? true;
        if (!is_bool($dryRun)) {
            return $this->error('"dryRun" must be a boolean.');
        }
        try {
            $content = $this->editor->reorder($args, $dryRun);
        } catch (FieldQueryException $e) {
            return $this->error($e->getMessage());
        }

        return [
            'isError'           => false,
            'structuredContent' => $content,
            'content'           => [['type' => 'text', 'text' => json_encode($content, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_PARTIAL_OUTPUT_ON_ERROR)]],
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
