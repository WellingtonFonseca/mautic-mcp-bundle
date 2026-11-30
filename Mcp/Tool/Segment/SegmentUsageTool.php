<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Segment;

class SegmentUsageTool extends AbstractSegmentTool
{
    public function name(): string
    {
        return 'segment_usage';
    }

    public function description(): string
    {
        return 'Where a segment is used: campaigns that use it as a source, other segments that filter on it, e-mails sent to it, and canDelete (false when another segment filters on it, the Mautic rule). Campaigns, e-mails and dependent segments are listed only if you may view them (campaign:campaigns / email:emails view permission; with viewown only your own, segments: your own plus global); canDelete still reflects all dependent segments. Read-only: changes nothing (it does not delete anything). Needs lead:lists:viewown or viewother. Same data as GET /api/segments/{id}/usage.';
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
        return $this->reader->usage($this->id($args));
    }
}
