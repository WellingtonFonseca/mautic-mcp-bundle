<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Field;

class FieldsApplyDefinitionTool extends AbstractFieldWriteTool
{
    public function name(): string
    {
        return 'fields_apply_definition';
    }

    public function description(): string
    {
        return 'WRITES custom fields (add-only): creates the fields of a definition (each needs a non-empty "description", saved with it; fields_get_definition exports it) (as exported by fields_get_definition, usually from another instance) that do not exist here yet, in the contact or company object (POST /api/mcp/fields/{object}/definition/apply). It NEVER changes, reorders or deletes an existing field. Report: created[], unchanged[] (same alias and type already here), typeMismatches[] (alias exists with another type: left as is), aliasCollisions[] (alias taken by the other object, reserved or malformed: refused, never renamed), invalid[], columnPending[] (field saved but its database column is created later by a background job: not usable yet, check with fields_get), limitHit (the column limit was reached: stops there, the rest is in notApplied[]). dryRun is true by default: it saves nothing and returns the report with a "confirmation" key; confirm_action applies it. Needs lead:fields:full (checked first).';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'object'     => ['type' => 'string', 'enum' => ['contact', 'company'], 'description' => 'Which object the fields belong to.'],
                'definition' => [
                    'type'                 => 'object',
                    'description'          => 'The export of fields_get_definition (only "fields" is used; up to 100 fields).',
                    'properties'           => ['fields' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => self::FIELD_PROPERTIES, 'required' => ['alias', 'label', 'type']]]],
                    'required'             => ['fields'],
                ],
                'dryRun'     => self::dryRunProperty(),
            ],
            'required'             => ['object', 'definition'],
            'additionalProperties' => false,
        ];
    }

    public function call(array $args): array
    {
        if ($bad = $this->unknown($args, ['object', 'definition', 'dryRun'])) {
            return $this->error($bad);
        }

        return $this->apply(['object' => $args['object'] ?? null, 'definition' => $args['definition'] ?? null], $args['dryRun'] ?? true);
    }
}
