<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Field;

class FieldsUsageTool extends AbstractFieldTool
{
    public function name(): string
    {
        return 'fields_usage';
    }

    public function description(): string
    {
        return 'List the segments whose filters use one core custom field (contact or company, by alias): usedInSegment, segmentCount and segments [{id,name}]. Segment names need lead:lists:viewother; without it only the count is returned and segmentsHidden=true. Read-only: changes nothing. Needs lead:fields:view (checked before the lookup). Use it before deciding to change or delete a field.';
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
        return $this->reader->usage($args);
    }
}
