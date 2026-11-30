<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Shortcut;

use MauticPlugin\MauticMcpBundle\Mcp\Tool\AnnotatedToolInterface;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Campaign\ContactCampaignEventsTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Campaign\ContactCampaignsTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Segment\ContactSegmentsTool;

/**
 * Shortcut: one call for what a contact is in. It only calls contact_segments, contact_campaigns and contact_campaign_events and joins
 * their answers; the permission checks are theirs, and a failure of any of them is returned as is.
 */
class ContactJourneyTool implements AnnotatedToolInterface
{
    use ShortcutTrait;

    public function __construct(
        private ContactSegmentsTool $segments,
        private ContactCampaignsTool $campaigns,
        private ContactCampaignEventsTool $events,
    ) {
    }

    public function name(): string
    {
        return 'contact_journey';
    }

    public function description(): string
    {
        return 'Shortcut for one contact: the segments it is in, the campaigns it is or was in and its latest campaign events, in one answer. It only calls contact_segments, contact_campaigns and contact_campaign_events (events: the latest "limit", default 20, max 100). Read-only: changes nothing. Needs lead:leads:viewown or viewother (viewown: only contacts you own) and campaign:campaigns:view* for the events.';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'contactId' => ['type' => 'integer', 'description' => 'Contact id.'],
                'limit'     => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20, 'description' => 'Latest events to return (max 100).'],
            ],
            'required'             => ['contactId'],
            'additionalProperties' => false,
        ];
    }

    public function call(array $args): array
    {
        if (null !== ($error = $this->unknown($args, ['contactId', 'limit']))) {
            return $error;
        }
        $contact = ['contactId' => $args['contactId'] ?? null];

        return $this->join([
            'segments'  => $this->segments->call($contact),
            'campaigns' => $this->campaigns->call($contact),
            'events'    => $this->events->call($contact + array_intersect_key($args, ['limit' => 1])),
        ], ['contactId' => $args['contactId'] ?? null]);
    }
}
