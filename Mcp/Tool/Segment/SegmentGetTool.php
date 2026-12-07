<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Segment;

class SegmentGetTool extends AbstractSegmentTool
{
    public function name(): string
    {
        return 'segment_get';
    }

    public function description(): string
    {
        return 'Get one segment: id, name, alias, description, published, global, lastBuilt, cached contactCount and its filters in compact form (glue, object, field, type, operator, value). Read-only: changes nothing. To understand what a filter field means, read glossary_get first. Needs lead:lists:viewown or viewother. Same segment data as core GET /api/segments/{id}, in the compact shape.';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'id'     => ['type' => 'integer', 'description' => 'Segment id.'],
            ],
            'required'             => ['id'],
            'additionalProperties' => false,
        ];
    }

    protected function allowed(): array
    {
        return ['id'];
    }

    protected function run(array $args): array
    {
        return $this->reader->get($this->id($args));
    }
}
