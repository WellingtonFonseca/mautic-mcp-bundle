<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Campaign;

class ContactCampaignsTool extends AbstractCampaignTool
{
    public function name(): string
    {
        return 'contact_campaigns';
    }

    public function description(): string
    {
        return 'List the campaigns one contact is or was in (id, name, published, dateAdded, manuallyAdded, manuallyRemoved). Read-only: changes nothing. Needs lead:leads:viewown or viewother (viewown: only contacts you own). Same data as core GET /api/contacts/{id}/campaigns, in the compact shape.';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'contactId' => ['type' => 'integer', 'description' => 'Contact id.'],
            ],
            'required'             => ['contactId'],
            'additionalProperties' => false,
        ];
    }

    protected function allowed(): array
    {
        return ['contactId'];
    }

    protected function run(array $args): array
    {
        return $this->reader->contactCampaigns($this->id($args, 'contactId'));
    }
}
