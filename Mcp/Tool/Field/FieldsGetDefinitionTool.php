<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Field;

class FieldsGetDefinitionTool extends AbstractFieldTool
{
    public function name(): string
    {
        return 'fields_get_definition';
    }

    public function description(): string
    {
        return 'Export the definition of the core custom fields of the contact or company object as clone-style JSON: definitionVersion (hash of the content) and fields [{alias,description,label,type,group,isPublished,isRequired,isFixed,isVisible,isListable,isUniqueIdentifier,order,defaultValue,properties}]. Default: all non-fixed fields; pass aliases to export only those (fixed ones allowed). "description" is the glossary text of the field, exported so fields_apply_definition can clone it (clone payload only: for the meaning of fields use glossary_get). Read-only: changes nothing, nothing is applied. Needs lead:fields:view (checked before the lookup).';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'object' => ['type' => 'string', 'enum' => ['contact', 'company'], 'description' => 'Which object the field belongs to.'],
                'aliases' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Optional field aliases to export; default all non-fixed fields.'],
            ],
            'required'             => ['object'],
            'additionalProperties' => false,
        ];
    }

    protected function allowed(): array
    {
        return ['object', 'aliases'];
    }

    protected function run(array $args): array
    {
        return $this->reader->definition($args);
    }
}
