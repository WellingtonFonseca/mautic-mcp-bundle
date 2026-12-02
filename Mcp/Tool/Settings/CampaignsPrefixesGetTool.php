<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Settings;

/**
 * Shortcut of settings_prefixes_get with kind=campaign fixed: same reader call, same output shape, same admin gate.
 */
class CampaignsPrefixesGetTool extends SettingsPrefixesGetTool
{
    public function name(): string
    {
        return 'campaigns_prefixes_get';
    }

    public function description(): string
    {
        return 'List the campaign prefixes (Configuration > Campaigns, setting campaign_prefixes of the Patches plugin), in typed order. Same data as settings_prefixes_get with kind=campaign fixed (that tool covers both campaign and segment prefixes). Returns "kinds" with the "campaign" block: "prefixes", "usage" (prefix => how many campaigns use it) and "unregisteredInUse" (prefixes still used by campaigns but removed from the list). No arguments (GET /api/settings/prefixes?kind=campaign). Read-only: changes nothing. Admin only. Fails when the Patches plugin is not installed.';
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

        return parent::call(['kind' => 'campaign']);
    }
}
