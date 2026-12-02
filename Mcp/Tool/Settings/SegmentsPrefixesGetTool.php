<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Settings;

/**
 * Shortcut of settings_prefixes_get with kind=segment fixed: same reader call, same output shape, same admin gate.
 */
class SegmentsPrefixesGetTool extends SettingsPrefixesGetTool
{
    public function name(): string
    {
        return 'segments_prefixes_get';
    }

    public function description(): string
    {
        return 'List the segment prefixes (Configuration > Segments, setting segment_prefixes of the Patches plugin), in typed order. Same data as settings_prefixes_get with kind=segment fixed (that tool covers both campaign and segment prefixes). Returns "kinds" with the "segment" block: "prefixes", "usage" (prefix => how many segments use it) and "unregisteredInUse" (prefixes still used by segments but removed from the list). No arguments (GET /api/settings/prefixes?kind=segment). Read-only: changes nothing. Admin only. Fails when the Patches plugin is not installed.';
    }

    public function inputSchema(): array
    {
        return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
    }

    public function call(array $args): array
    {
        if ($bad = $this->unknownArgs($args, [])) {
            return $this->error($bad);
        }

        return parent::call(['kind' => 'segment']);
    }
}
