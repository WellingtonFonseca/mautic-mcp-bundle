<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Settings;

use Mautic\CoreBundle\Helper\UserHelper;
use MauticPlugin\MauticMcpBundle\Service\Settings\SettingsReplicator;

class SettingsDiffTool extends AbstractSettingsTool
{
    public function __construct(UserHelper $userHelper, private SettingsReplicator $replicator)
    {
        parent::__construct($userHelper);
    }

    public function name(): string
    {
        return 'settings_diff';
    }

    public function description(): string
    {
        return 'Compare an export payload (from settings_export on the reference instance) with the settings of THIS instance, key by key (POST /api/settings/diff). Read-only: changes nothing, same report as settings_apply with dryRun true. "keys" narrows the comparison to the settings or groups the user asked for (e.g. ["contact_columns"] or ["prefixes"]); omitted = every key in the payload; an empty list is rejected (400). Per key: before, after (what an apply would save), changed, diff{added, removed, moved}, warnings (e.g. a column alias that is not a contact field here is skipped), error (key cannot be applied here, e.g. plugin missing). "modes" {key: replace|merge} overrides the default (replace). Admin only.';
    }

    public function annotations(): array
    {
        return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true];
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'settings' => ['type' => 'object', 'description' => 'The export payload exactly as settings_export returned it (settings{key: value} is what counts).'],
                'keys'     => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Setting keys or group names to compare (contact_columns, campaign_prefixes, segment_prefixes, prefixes, or the P4 groups sender, locale_time, import_export, patches_flags, unsubscribe). Omit for every key in the payload.'],
                'modes'    => ['type' => 'object', 'description' => 'Per key: replace (default) or merge (prefixes only; every other key is always replace). Example {"campaign_prefixes": "merge"}.'],
                'strict'   => ['type' => 'boolean', 'default' => false, 'description' => 'true: any problem on any key fails the whole call instead of skipping it with a warning.'],
            ],
            'required'             => ['settings'],
            'additionalProperties' => false,
        ];
    }

    public function call(array $args): array
    {
        if ($bad = $this->unknownArgs($args, ['settings', 'keys', 'modes', 'strict'])) {
            return $this->error($bad);
        }
        $keys   = $args['keys'] ?? null;
        $modes  = $args['modes'] ?? [];
        $strict = $args['strict'] ?? false;
        if (!is_array($args['settings'] ?? null) || (null !== $keys && !is_array($keys)) || !is_array($modes) || !is_bool($strict)) {
            return $this->error('"settings" must be the export payload; keys a list of strings; modes an object {key: replace|merge}; strict a boolean.');
        }

        return $this->run(fn (): array => $this->replicator->replicate($args['settings'], null === $keys ? null : array_values(array_map('strval', $keys)), $modes, $strict, true, '', false));
    }
}
