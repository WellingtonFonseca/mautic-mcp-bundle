<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Field;

class FieldsGetTool extends AbstractFieldTool
{
    public function name(): string
    {
        return 'fields_get';
    }

    public function description(): string
    {
        return 'Get one core custom field of the contact or the company object by alias: the fields_list data plus defaultValue, properties (e.g. list options of a select) and usedInSegment (true when a segment filter uses it, so it could not be deleted). columnPending=true means the database column was not created yet: do not treat the field as ready. The field carries its description (empty text when none) and the result a glossaryHint. Read-only: changes nothing. Needs lead:fields:view (checked before the lookup). Same field as core GET /api/fields/{contact|company}/{id}.';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'object' => ['type' => 'string', 'enum' => ['contact', 'company'], 'description' => 'Which object the field belongs to.'],
                'alias'  => ['type' => 'string', 'description' => 'Field alias (see fields_list).'],
            ],
            'required'             => ['object', 'alias'],
            'additionalProperties' => false,
        ];
    }

    protected function allowed(): array
    {
        return ['object', 'alias'];
    }

    protected function run(array $args): array
    {
        return $this->reader->get($args) + ['glossaryHint' => 'The description of the field is in the result; for other terms call glossary_get {"search": "<alias or label>"} to read what a field means before using it in a segment or filter.'];
    }
}
