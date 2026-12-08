<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Field;

use MauticPlugin\MauticMcpBundle\Exception\FieldQueryException;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\AnnotatedToolInterface;
use MauticPlugin\MauticMcpBundle\Service\Field\FieldEditor;

class FieldsSetDescriptionTool implements AnnotatedToolInterface
{
    public function __construct(private FieldEditor $editor)
    {
    }

    public function name(): string
    {
        return 'fields_set_description';
    }

    public function description(): string
    {
        return 'WRITES (replaces data): sets or REPLACES the glossary description of ONE existing custom field of the contact or company object (fixed core fields too) (PATCH /api/mcp/fields/{object}/{alias}/description), or of ONE field of a Custom Object (object=custom_object + customObject = the Custom Object alias; PATCH /api/mcp/custom-objects/{customObject}/fields/{alias}/description; needs the Custom Objects plugin, else an error). Only the glossary text is written, never the Custom Object definition. Nothing else of the field changes; the old text is overwritten. The AI glossary is marked stale and rebuilt on next use. Report: object, alias, dryRun, applied, from (current text, empty when none), to (new text), unchanged (true when from equals to: nothing is written). dryRun is true by default: it saves nothing and returns the report with a "confirmation" key (valid 7 days): confirm_action with that key and "sim" applies it. Needs lead:fields:full (checked first) for contact/company; for custom_object it needs view and edit permission on that Custom Object.';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'object'      => ['type' => 'string', 'enum' => ['contact', 'company', 'custom_object'], 'description' => 'Which object the field belongs to. custom_object needs "customObject".'],
                'customObject' => ['type' => 'string', 'description' => 'Alias of the Custom Object (see custom_objects_list). Only with object=custom_object.'],
                'alias'       => ['type' => 'string', 'description' => 'Alias of the existing field (see fields_list).'],
                'description' => ['type' => 'string', 'description' => 'What the field and its values mean (1 to 1000 characters). Cannot be empty.'],
                'dryRun'      => ['type' => 'boolean', 'default' => true, 'description' => 'Default true: only reports from/to, with a "confirmation" key (valid 7 days): confirm_action with that key and "sim" applies it. false writes directly, without a key.'],
            ],
            'required'             => ['object', 'alias', 'description'],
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
        $unknown = array_diff(array_keys($args), ['object', 'customObject', 'alias', 'description', 'dryRun']);
        if ([] !== $unknown) {
            return $this->error('Unknown argument: '.implode(', ', $unknown).'.');
        }
        $dryRun = $args['dryRun'] ?? true;
        if (!is_bool($dryRun)) {
            return $this->error('"dryRun" must be a boolean.');
        }
        try {
            $content = $this->editor->setDescription($args, $dryRun);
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
