<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Field;

class FieldsListTool extends AbstractFieldTool
{
    public function name(): string
    {
        return 'fields_list';
    }

    public function description(): string
    {
        return 'List the core custom fields of the contact or the company object (id, label, alias, type, group, published, required, fixed, visible, listable, uniqueIdentifier, order, columnPending), ordered by field order. columnPending=true means the database column of the field was not created yet (background job pending): do not treat that field as ready. Optional "search" matches part of the label or alias; "publishedOnly" hides unpublished fields. Each field carries its description (empty text when none); the result carries a glossaryHint. Read-only: changes nothing. Needs lead:fields:view (checked before any lookup). Same fields as core GET /api/fields/{contact|company}.';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'object'        => ['type' => 'string', 'enum' => ['contact', 'company'], 'description' => 'Which object the fields belong to.'],
                'search'        => ['type' => 'string', 'description' => 'Part of the label or alias.'],
                'publishedOnly' => ['type' => 'boolean', 'default' => false],
            ],
            'required'             => ['object'],
            'additionalProperties' => false,
        ];
    }

    protected function allowed(): array
    {
        return ['object', 'search', 'publishedOnly'];
    }

    protected function run(array $args): array
    {
        return $this->reader->list($args) + ['glossaryHint' => 'Each field carries its description; for other terms call glossary_get {"search": "<alias or label>"} to read what a field means before using it in a segment or filter.'];
    }
}
