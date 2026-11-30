<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Segment;

class SegmentContactsTool extends AbstractSegmentTool
{
    public function name(): string
    {
        return 'segment_contacts';
    }

    public function description(): string
    {
        return 'List the contacts of a segment: id, email and name only, ordered by contact id, with the total. "manual": any (default, current members), added (manually added by a user) or removed (manually removed). Read-only: changes nothing. Needs lead:lists:view* and lead:leads:view* (viewown: only contacts you own). Same data as GET /api/segments/{id}/contacts.';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'id'     => ['type' => 'integer', 'description' => 'Segment id.'],
                'manual' => ['type' => 'string', 'enum' => ['any', 'added', 'removed'], 'default' => 'any'],
                'start'  => ['type' => 'integer', 'minimum' => 0, 'default' => 0, 'description' => 'Rows to skip.'],
                'limit'  => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20, 'description' => 'Rows to return (max 100).'],
            ],
            'required'             => ['id'],
            'additionalProperties' => false,
        ];
    }

    protected function allowed(): array
    {
        return ['id', 'start', 'limit', 'manual'];
    }

    protected function run(array $args): array
    {
        return $this->reader->contacts($this->id($args), $args);
    }
}
