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
        return 'Where a segment is used: campaigns that use it as a source, other segments that filter on it, e-mails sent to it, and canDelete (false when another segment filters on it, the Mautic rule). Campaign and e-mail names are included only if you may view campaigns / e-mails, ids otherwise. Read-only: changes nothing (it does not delete anything). Needs lead:lists:viewown or viewother. Same data as GET /api/segments/{id}/usage.';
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
