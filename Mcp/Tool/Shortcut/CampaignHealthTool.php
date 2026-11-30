<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Shortcut;

use MauticPlugin\MauticMcpBundle\Mcp\Tool\AnnotatedToolInterface;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Campaign\CampaignGetTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Campaign\CampaignStatsTool;

/**
 * Shortcut: a campaign and its numbers in one call. It only calls campaign_get and campaign_stats, joins their answers and lists the
 * events they show as failed or overdue; the permission checks are theirs, and a failure of either is returned as is.
 */
class CampaignHealthTool implements AnnotatedToolInterface
{
    use ShortcutTrait;

    public function __construct(private CampaignGetTool $get, private CampaignStatsTool $stats)
    {
    }

    public function name(): string
    {
        return 'campaign_health';
    }

    public function description(): string
    {
        return 'Shortcut for one campaign: its definition (campaign_get) and its numbers (campaign_stats) in one answer, plus "attention": the events with failed contacts in the period or scheduled contacts already overdue. It only calls campaign_get and campaign_stats. Period: dateFrom/dateTo as YYYY-MM-DD (default: the last 30 days). Read-only: changes nothing. Needs campaign:campaigns:viewown or viewother.';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'id'       => ['type' => 'integer', 'description' => 'Campaign id.'],
                'dateFrom' => ['type' => 'string', 'description' => 'YYYY-MM-DD. Default: dateTo minus 30 days.'],
                'dateTo'   => ['type' => 'string', 'description' => 'YYYY-MM-DD. Default: today (UTC).'],
            ],
            'required'             => ['id'],
            'additionalProperties' => false,
        ];
    }

    public function call(array $args): array
    {
        if (null !== ($error = $this->unknown($args, ['id', 'dateFrom', 'dateTo']))) {
            return $error;
        }

        $results = [
            'campaign' => $this->get->call(array_intersect_key($args, ['id' => 1])),
            'stats'    => $this->stats->call($args),
        ];

        $attention = [];
        foreach ($results['stats']['structuredContent']['events'] ?? [] as $event) {
            if ($event['failed'] > 0 || $event['overdue'] > 0) {
                $attention[] = ['eventId' => $event['id'], 'name' => $event['name'], 'failed' => $event['failed'], 'overdue' => $event['overdue']];
            }
        }

        return $this->join($results, ['attention' => $attention]);
    }
}
