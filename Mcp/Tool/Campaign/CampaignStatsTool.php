<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Campaign;

class CampaignStatsTool extends AbstractCampaignTool
{
    public function name(): string
    {
        return 'campaign_stats';
    }

    public function description(): string
    {
        return 'How a campaign is running: contacts active and removed, and per event how many contacts were triggered, took the "no" path (nonActionPath) and failed in the period, plus how many are scheduled now and how many of those are overdue (trigger date already passed). Period: dateFrom/dateTo as YYYY-MM-DD (default: the last 30 days; at most 366 days). Read-only: changes nothing. Needs campaign:campaigns:viewown or viewother. Same data as GET /api/campaigns/{id}/stats.';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'id' => ['type' => 'integer', 'description' => 'Campaign id.'],
                'dateFrom' => ['type' => 'string', 'description' => 'YYYY-MM-DD. Default: dateTo minus 30 days.'],
                'dateTo' => ['type' => 'string', 'description' => 'YYYY-MM-DD. Default: today (UTC).'],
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
