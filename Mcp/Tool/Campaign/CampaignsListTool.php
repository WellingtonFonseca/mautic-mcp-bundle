<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Campaign;

class CampaignsListTool extends AbstractCampaignTool
{
    public function name(): string
    {
        return 'campaigns_list';
    }

    public function description(): string
    {
        return 'List campaigns (id, name, published, category, publishUp/publishDown, dates and the number of current members) ordered by name, with the total. "search" matches the name; "publishedOnly" hides unpublished ones. Read-only: changes nothing. Needs campaign:campaigns:viewown or viewother (viewown: only campaigns you created). Same campaigns as core GET /api/campaigns, in the compact shape plus member counts.';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'search' => ['type' => 'string', 'description' => 'Part of the campaign name.'],
                'publishedOnly' => ['type' => 'boolean', 'default' => false],
                'start' => ['type' => 'integer', 'minimum' => 0, 'default' => 0, 'description' => 'Rows to skip.'],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20, 'description' => 'Rows to return (max 100).'],
            ],
            'required'             => [],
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
