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
        return 'WRITES custom fields (add-only): creates the fields of a definition (as exported by fields_get_definition, usually from another instance) that do not exist here yet, in the contact or company object (POST /api/mcp/fields/{object}/definition/apply). Each NEW field needs a non-empty "description" (saved with it): a new field without one is listed in missingDescription (dryRun) and a real apply is REFUSED AS A WHOLE (nothing is created) unless "descriptions" {alias: text} covers every one of them. It NEVER changes, reorders or deletes an existing field; the only thing it may write on an existing field (same alias and type) is its description, copied from the definition ONLY when the target has none (descriptionCopied[]); a different existing description is never overwritten (descriptionKept[]). Report: created[], unchanged[] (same alias and type already here), typeMismatches[] (alias exists with another type: left as is), aliasCollisions[] (alias taken by the other object, reserved or malformed: refused, never renamed), invalid[], columnPending[] (field saved but its database column is created later by a background job: not usable yet, check with fields_get), limitHit (the column limit was reached: stops there, the rest is in notApplied[]). dryRun is true by default: it saves nothing and returns the report with a "confirmation" key; confirm_action applies it. Needs lead:fields:full (checked first).';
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
                'descriptions' => ['type' => 'object', 'description' => 'Optional {alias: text}: the description of NEW fields whose definition has none (up to 1000 characters each). Needed for every field listed in missingDescription before a real apply.', 'additionalProperties' => ['type' => 'string']],
                'dryRun'     => self::dryRunProperty(),
            ],
            'required'             => ['object', 'definition'],
            'additionalProperties' => false,
        ];
    }

    public function call(array $args): array
    {
        if ($bad = $this->unknown($args, ['object', 'definition', 'descriptions', 'dryRun'])) {
            return $this->error($bad);
        }

        return $this->apply(['object' => $args['object'] ?? null, 'definition' => $args['definition'] ?? null] + (isset($args['descriptions']) ? ['descriptions' => $args['descriptions']] : []), $args['dryRun'] ?? true);
    }
}
