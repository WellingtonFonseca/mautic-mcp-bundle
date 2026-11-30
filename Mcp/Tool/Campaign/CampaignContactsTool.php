<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Campaign;

class CampaignContactsTool extends AbstractCampaignTool
{
    public function name(): string
    {
        return 'campaign_contacts';
    }

    public function description(): string
    {
        return 'List the current members of a campaign: id, email and name only, ordered by contact id, with the total (contacts manually removed are not listed). Read-only: changes nothing. Needs campaign:campaigns:view* and lead:leads:view* (viewown: only contacts you own). Same data as core GET /api/campaigns/{id}/contacts, in the compact shape.';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'id' => ['type' => 'integer', 'description' => 'Campaign id.'],
                'start' => ['type' => 'integer', 'minimum' => 0, 'default' => 0, 'description' => 'Rows to skip.'],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20, 'description' => 'Rows to return (max 100).'],
            ],
            'required'             => ['id'],
            'additionalProperties' => false,
        ];
    }

    protected function allowed(): array
    {
        return ['id', 'start', 'limit'];
    }

    protected function run(array $args): array
    {
        return $this->reader->contacts($this->id($args), $args);
    }
}
