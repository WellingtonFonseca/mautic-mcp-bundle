<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Settings;

use Mautic\CoreBundle\Helper\UserHelper;
use MauticPlugin\MauticMcpBundle\Service\Settings\SettingsReader;

class SettingsPrefixesGetTool extends AbstractSettingsTool
{
    public function __construct(UserHelper $userHelper, private SettingsReader $settings)
    {
        parent::__construct($userHelper);
    }

    public function name(): string
    {
        return 'settings_prefixes_get';
    }

    public function description(): string
    {
        return 'Read the registered prefixes of BOTH campaigns and segments (Configuration > Campaigns / Segments). Shortcuts with one kind fixed: campaigns_prefixes_get and segments_prefixes_get (same data). Source: (settings campaign_prefixes / segment_prefixes of the Patches plugin), in typed order. Per kind: "prefixes", "usage" (prefix => how many campaigns/segments use it) and "unregisteredInUse" (prefixes still used by items but removed from the list). Optional "kind" campaign|segment; omitted = both (GET /api/settings/prefixes). Read-only: changes nothing. Admin only. Fails when the Patches plugin is not installed.';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => ['kind' => ['type' => 'string', 'enum' => ['campaign', 'segment'], 'description' => 'Only this kind; omit for both.']],
            'additionalProperties' => false,
        ];
    }

    public function call(array $args): array
    {
        if ($bad = $this->unknownArgs($args, ['kind'])) {
            return $this->error($bad);
        }
        $kind = isset($args['kind']) && is_string($args['kind']) ? $args['kind'] : null;

        return $this->run(fn (): array => ['kinds' => $this->settings->prefixes($kind)]);
    }
}
