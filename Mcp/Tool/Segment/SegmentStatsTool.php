<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Segment;

class SegmentStatsTool extends AbstractSegmentTool
{
    public function name(): string
    {
        return 'segment_stats';
    }

    public function description(): string
    {
        return 'Growth of one segment per day over a period: contacts added, removed and the running total, plus the cached contactCount and the last build date. Period: dateFrom/dateTo as YYYY-MM-DD (default: the last 30 days; at most 366 days). Read-only: changes nothing. Needs lead:lists:viewown or viewother. Same data as GET /api/segments/{id}/stats.';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'id'     => ['type' => 'integer', 'description' => 'Segment id.'],
                'dateFrom' => ['type' => 'string', 'description' => 'YYYY-MM-DD. Default: dateTo minus 30 days.'],
                'dateTo'   => ['type' => 'string', 'description' => 'YYYY-MM-DD. Default: today (UTC).'],
            ],
            'required'             => ['id'],
            'additionalProperties' => false,
        ];
    }

    protected function allowed(): array
    {
        return ['id', 'dateFrom', 'dateTo'];
    }

    protected function run(array $args): array
    {
        return $this->reader->stats($this->id($args), $args);
    }
}
