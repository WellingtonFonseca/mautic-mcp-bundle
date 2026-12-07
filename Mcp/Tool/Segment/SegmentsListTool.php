<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Segment;

class SegmentsListTool extends AbstractSegmentTool
{
    public function name(): string
    {
        return 'segments_list';
    }

    public function description(): string
    {
        return 'List the Mautic segments (id, name, alias, published, global, filterCount, contactCount), ordered by name. Optional "search" matches part of the name or alias; "publishedOnly" hides unpublished ones. contactCount is the cached count (as the segment list screen shows), it may lag until the segment is rebuilt. Read-only: changes nothing. To understand what a filter field means, read glossary_get first. Needs lead:lists:viewown or viewother (viewown: own and global segments only). Same data as GET /api/segments/list/overview.';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'search'        => ['type' => 'string', 'description' => 'Part of the name or alias.'],
                'publishedOnly' => ['type' => 'boolean', 'default' => false],
                'start'  => ['type' => 'integer', 'minimum' => 0, 'default' => 0, 'description' => 'Rows to skip.'],
                'limit'  => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20, 'description' => 'Rows to return (max 100).'],
            ],
            'additionalProperties' => false,
        ];
    }

    protected function allowed(): array
    {
        return ['search', 'publishedOnly', 'start', 'limit'];
    }

    protected function run(array $args): array
    {
        return $this->reader->overview($args);
    }
}
