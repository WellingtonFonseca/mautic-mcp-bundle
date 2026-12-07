<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Field;

use MauticPlugin\MauticMcpBundle\Exception\FieldQueryException;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\AnnotatedToolInterface;
use MauticPlugin\MauticMcpBundle\Service\Field\FieldEditor;

class FieldsDeleteTool implements AnnotatedToolInterface
{
    public function __construct(private FieldEditor $editor)
    {
    }

    public function name(): string
    {
        return 'fields_delete';
    }

    public function description(): string
    {
        return 'WRITES (changes data, destructive, irreversible): deletes ONE custom field of the contact or company object (DELETE /api/mcp/fields/{object}/{alias}), DROPPING its database column and EVERY value stored in it. Report: deletable, blockedBy[{code,message}], rowsWithValue (rows holding a value; null when the column is not created yet; "unknown" when the scan was capped at 100000 rows or timed out), warnings[]. REFUSED, never applied, no override: a field used by any segment filter (code used_in_segment; remove it from the segments first, see fields_usage), a fixed core field, a unique identifier field, a field whose column is still pending, a field locked by another user. dryRun is true by default: it deletes nothing and returns the report with a "confirmation" key; confirm_action applies it. With dryRun false the delete runs directly and confirmAlias must equal alias. Needs lead:fields:full (checked first).';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'object'       => ['type' => 'string', 'enum' => ['contact', 'company'], 'description' => 'Which object the field belongs to.'],
                'alias'        => ['type' => 'string', 'description' => 'Alias of the field to delete (see fields_list).'],
                'confirmAlias' => ['type' => 'string', 'description' => 'Only needed with dryRun false: must repeat alias exactly.'],
                'dryRun'       => ['type' => 'boolean', 'default' => true, 'description' => 'Default true: only reports what would be deleted, with a "confirmation" key (valid 7 days): confirm_action with that key and "sim" applies it. false deletes directly (needs confirmAlias).'],
            ],
            'required'             => ['object', 'alias'],
            'additionalProperties' => false,
        ];
    }

    public function outputSchema(): array
    {
        return ['type' => 'object'];
    }

    public function annotations(): array
    {
        return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false];
    }

    public function call(array $args): array
    {
        $unknown = array_diff(array_keys($args), ['object', 'alias', 'confirmAlias', 'dryRun']);
        if ([] !== $unknown) {
            return $this->error('Unknown argument: '.implode(', ', $unknown).'.');
        }
        $dryRun = $args['dryRun'] ?? true;
        if (!is_bool($dryRun)) {
            return $this->error('"dryRun" must be a boolean.');
        }
        try {
            $content = $this->editor->delete($args, $dryRun);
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
