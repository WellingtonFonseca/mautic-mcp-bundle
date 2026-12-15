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
        return 'Export settings as portable JSON (format, instance, exportedAt, settings{key: value}, skipped[]) to copy them to another Mautic (GET /api/settings/export). "keys" lists the settings or groups to export, e.g. ["contact_columns"] or ["prefixes"] (group of campaign_prefixes + segment_prefixes); ask for only what the user wants copied. Omitted = the default bundle (every allowlisted setting meant to be identical on all instances; the groups sender (mailer_from_name, mailer_from_email, mailer_reply_to_email), locale_time (locale, default_timezone, date_format_full/short/dateonly/timeonly), import_export (contact_export_in_background, background_import_if_more_rows_than, parallel_import_limit) and patches_flags (patches_segment_filters_ui) and unsubscribe (show_contact_preferences = the unsubscribe link opens the contact preferences page instead of unsubscribing at once; show_contact_frequency, show_contact_pause_dates, show_contact_preferred_channels, show_contact_categories, show_contact_segments = what that page shows; all true/false) are NEVER in it: ask for them by key or group name, one group at a time). Only allowlisted keys exist: no secrets (no mailer_dsn, passwords, site_url, db_*). List keys are arrays of strings; the other keys are one value each (string, true/false, integer; mailer_reply_to_email null = none). Read-only: changes nothing. Admin only.';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => ['keys' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Setting keys or group names (contact_columns, campaign_prefixes, segment_prefixes, prefixes, or the P4 groups sender, locale_time, import_export, patches_flags, unsubscribe). Omit for the default bundle.']],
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
