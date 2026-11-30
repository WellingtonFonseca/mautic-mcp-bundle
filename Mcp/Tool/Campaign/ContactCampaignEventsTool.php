<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Campaign;

class ContactCampaignEventsTool extends AbstractCampaignTool
{
    public function name(): string
    {
        return 'contact_campaign_events';
    }

    public function description(): string
    {
        return 'List the campaign events one contact went through, newest first, scheduled ones included (event, type, campaign, triggeredAt, triggerDate, scheduled, nonActionPath, failed), with the total. Without "campaignId" it covers all campaigns you may view. Read-only: changes nothing. Needs lead:leads:view* (viewown: only contacts you own) and campaign:campaigns:view*. Same data as core GET /api/campaigns[/{campaignId}]/events/contact/{contactId}, in the compact shape.';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'contactId' => ['type' => 'integer', 'description' => 'Contact id.'],
                'campaignId' => ['type' => 'integer', 'description' => 'Only this campaign. Default: all.'],
                'start' => ['type' => 'integer', 'minimum' => 0, 'default' => 0, 'description' => 'Rows to skip.'],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20, 'description' => 'Rows to return (max 100).'],
            ],
            'required'             => ['contactId'],
            'additionalProperties' => false,
        ];
    }

    protected function allowed(): array
    {
        return ['contactId', 'campaignId', 'start', 'limit'];
    }

    protected function run(array $args): array
    {
        return $this->reader->contactEvents($this->id($args, 'contactId'), $args);
    }
}
