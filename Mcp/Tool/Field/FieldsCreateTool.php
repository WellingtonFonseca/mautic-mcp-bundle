<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Field;

class FieldsCreateTool extends AbstractFieldWriteTool
{
    public function name(): string
    {
        return 'fields_create';
    }

    public function description(): string
    {
        return 'WRITES custom fields (add-only): creates ONE field ("description" is required and is saved with it) in the contact or company object (POST /api/mcp/fields/{object}/create). Same service and report as fields_apply_definition with a single field: created[], unchanged[], typeMismatches[], aliasCollisions[] (alias taken, reserved or malformed: refused, never renamed), invalid[], columnPending[] (database column is created later by a background job: not usable yet), limitHit. It never changes an existing field. dryRun is true by default: it saves nothing and returns the report with a "confirmation" key; confirm_action applies it. Needs lead:fields:full (checked first).';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'object' => ['type' => 'string', 'enum' => ['contact', 'company'], 'description' => 'Which object the field belongs to.'],
            ] + self::FIELD_PROPERTIES + ['dryRun' => self::dryRunProperty()],
            'required'             => ['object', 'alias', 'label', 'type'],
            'additionalProperties' => false,
        ];
    }

    public function call(array $args): array
    {
        if ($bad = $this->unknown($args, ['object', 'dryRun', ...array_keys(self::FIELD_PROPERTIES)])) {
            return $this->error($bad);
        }
        if ('' === trim(is_string($args['description'] ?? null) ? $args['description'] : '')) {
            return $this->error('"description" is required (what the field and its values mean, up to 1000 characters). Nothing was written.');
        }
        $dryRun = $args['dryRun'] ?? true;
        $object = $args['object'] ?? null;
        unset($args['object'], $args['dryRun']);

        return $this->apply(['object' => $object, 'definition' => ['fields' => [$args]]], $dryRun);
    }
}
