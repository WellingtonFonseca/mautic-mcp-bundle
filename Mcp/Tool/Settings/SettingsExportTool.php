<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Settings;

use Mautic\CoreBundle\Helper\UserHelper;
use MauticPlugin\MauticMcpBundle\Service\Settings\SettingsReader;

class SettingsExportTool extends AbstractSettingsTool
{
    public function __construct(UserHelper $userHelper, private SettingsReader $settings)
    {
        parent::__construct($userHelper);
    }

    public function name(): string
    {
        return 'settings_export';
    }

    public function description(): string
    {
        return 'Export settings as portable JSON (format, instance, exportedAt, settings{key: value}, skipped[]) to copy them to another Mautic (GET /api/settings/export). "keys" lists the settings or groups to export, e.g. ["contact_columns"] or ["prefixes"] (group of campaign_prefixes + segment_prefixes); ask for only what the user wants copied. Omitted = the default bundle (every allowlisted setting meant to be identical on all instances; per-instance settings such as the mail sender are never in it). Only allowlisted keys exist: no secrets. Read-only: changes nothing. Admin only.';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => ['keys' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Setting keys or group names (contact_columns, campaign_prefixes, segment_prefixes, prefixes). Omit for the default bundle.']],
            'additionalProperties' => false,
        ];
    }

    public function call(array $args): array
    {
        if ($bad = $this->unknownArgs($args, ['keys'])) {
            return $this->error($bad);
        }
        $keys = isset($args['keys']) && is_array($args['keys']) ? array_values(array_map('strval', $args['keys'])) : null;

        return $this->run(fn (): array => $this->settings->export($keys));
    }
}
