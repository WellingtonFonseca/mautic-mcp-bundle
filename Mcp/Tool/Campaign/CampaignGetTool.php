<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Campaign;

class CampaignGetTool extends AbstractCampaignTool
{
    public function name(): string
    {
        return 'campaign_get';
    }

    public function description(): string
    {
        return 'Get one campaign: id, name, description, published, category, dates, current member count, the segments and forms that feed it, and its events in compact form (id, name, type, kind action/condition/decision, parent event id, path yes/no, trigger mode and delay). Read-only: changes nothing. Needs campaign:campaigns:viewown or viewother. Same campaign as core GET /api/campaigns/{id}, in the compact shape.';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'id' => ['type' => 'integer', 'description' => 'Campaign id.'],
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
