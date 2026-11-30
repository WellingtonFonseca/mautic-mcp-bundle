<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Segment;

class ContactSegmentsTool extends AbstractSegmentTool
{
    public function name(): string
    {
        return 'contact_segments';
    }

    public function description(): string
    {
        return 'List the segments one contact belongs to (id, name, alias; manually removed ones are not listed). Read-only: changes nothing. Needs lead:leads:viewown or viewother (viewown: only contacts you own). Same data as core GET /api/contacts/{id}/segments, in the compact shape.';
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
        return $this->reader->contactSegments($this->id($args, 'contactId'));
    }
}
