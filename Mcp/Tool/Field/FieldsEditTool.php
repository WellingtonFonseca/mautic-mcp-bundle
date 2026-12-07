<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Field;

use MauticPlugin\MauticMcpBundle\Exception\FieldQueryException;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\AnnotatedToolInterface;
use MauticPlugin\MauticMcpBundle\Service\Field\FieldEditor;

class FieldsEditTool implements AnnotatedToolInterface
{
    public function __construct(private FieldEditor $editor)
    {
    }

    public function name(): string
    {
        return 'fields_edit';
    }

    public function description(): string
    {
        return 'WRITES (changes data, destructive): edits ONE existing custom field of the contact or company object (PATCH /api/mcp/fields/{object}/{alias}). changes may carry label, description (required when the field has none yet; also on fixed fields), group, defaultValue, required, visible, listable, publiclyUpdatable, unique, published, charLengthLimit, options (select, multiselect, lookup: the full new list). Report: changes{name:{from,to}}, unchanged[], affectedRows (rows holding a value; null when not counted, i.e. the edit does not need a count or the column is not created yet; "unknown" when the scan was capped at 100000 rows or timed out), warnings[] (e.g. changing "unique" affects contact dedupe and merge). REFUSED, never applied: changing alias or type; any change but label and visible on a fixed core field; a charLengthLimit below the longest stored value; removing a list option that any row still holds (always refused, no override; also refused when the check cannot finish). It never deletes a field or a value. dryRun is true by default: it saves nothing and returns the report with a "confirmation" key; confirm_action applies it. Reorder with fields_reorder. Needs lead:fields:full (checked first).';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'object'  => ['type' => 'string', 'enum' => ['contact', 'company'], 'description' => 'Which object the field belongs to.'],
                'alias'   => ['type' => 'string', 'description' => 'Alias of the existing field (see fields_list).'],
                'changes' => [
                    'type'                 => 'object',
                    'description'          => 'Only the properties to change.',
                    'properties'           => [
                        'label'             => ['type' => 'string'],
                        'description'       => ['type' => 'string', 'description' => 'What the field and its values mean (1 to 1000 characters; the AI glossary uses it). REQUIRED when the field has no description yet; cannot be emptied.'],
                        'group'             => ['type' => 'string'],
                        'defaultValue'      => ['type' => ['string', 'number', 'boolean', 'null']],
                        'required'          => ['type' => 'boolean'],
                        'visible'           => ['type' => 'boolean'],
                        'listable'          => ['type' => 'boolean'],
                        'publiclyUpdatable' => ['type' => 'boolean'],
                        'unique'            => ['type' => 'boolean', 'description' => 'Unique identifier: affects contact dedupe and merge (a warning is returned).'],
                        'published'         => ['type' => 'boolean'],
                        'charLengthLimit'   => ['type' => ['integer', 'null'], 'description' => '1 to 191; refused below the longest stored value.'],
                        'options'           => ['type' => 'array', 'description' => 'The FULL new option list (strings or {label,value}); removing an option rows still hold is refused.', 'items' => ['type' => ['string', 'object']]],
                    ],
                    'additionalProperties' => false,
                    'minProperties'        => 1,
                ],
                'dryRun'  => ['type' => 'boolean', 'default' => true, 'description' => 'Default true: only reports what would change, with a "confirmation" key (valid 7 days): confirm_action with that key and "sim" applies it. false edits directly, without a key.'],
            ],
            'required'             => ['object', 'alias', 'changes'],
            'additionalProperties' => false,
        ];
    }

    public function outputSchema(): array
    {
        return ['type' => 'object'];
    }

    public function annotations(): array
    {
        return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true];
    }

    public function call(array $args): array
    {
        $unknown = array_diff(array_keys($args), ['object', 'alias', 'changes', 'dryRun']);
        if ([] !== $unknown) {
            return $this->error('Unknown argument: '.implode(', ', $unknown).'.');
        }
        $dryRun = $args['dryRun'] ?? true;
        if (!is_bool($dryRun)) {
            return $this->error('"dryRun" must be a boolean.');
        }
        try {
            $content = $this->editor->edit($args, $dryRun);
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
