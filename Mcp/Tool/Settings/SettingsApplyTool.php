<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Settings;

use Mautic\CoreBundle\Helper\UserHelper;
use MauticPlugin\MauticMcpBundle\Service\Settings\SettingsReplicator;
use MauticPlugin\MauticMcpBundle\Service\Settings\SettingsWriter;

class SettingsApplyTool extends AbstractSettingsWriteTool
{
    public function __construct(UserHelper $userHelper, SettingsWriter $writer, private SettingsReplicator $replicator)
    {
        parent::__construct($userHelper, $writer);
    }

    public function name(): string
    {
        return 'settings_apply';
    }

    public function description(): string
    {
        return 'WRITES settings of THIS instance (app/config/local.php) from an export payload taken on the reference instance with settings_export (POST /api/settings/apply). Apply only what the user asked: "keys" names the settings or groups (e.g. ["contact_columns"] or ["prefixes"]); omitted = every key in the payload; an empty list is rejected (400). Default mode is replace: the saved value becomes the payload value (prefixes not in it are REMOVED from the list; campaigns/segments keep their prefix); "modes" {key: replace|merge} overrides it (merge = prefixes only, adds). A contact column alias that is not a field here is skipped with a warning. Single-value keys are validated (emails, locale such as pt_BR, timezone such as America/Sao_Paulo, true/false, integers of 0 or more) and a bad value is an error on that key. Example: ["sender"] copies the mail sender, ["locale_time"] the locale, timezone and date formats, ["unsubscribe"] the show_contact_* options of the unsubscribe page. dryRun is true by default: it saves nothing and returns the same report as settings_diff. strict true: any problem on any key saves NOTHING (all or nothing); false: a key with a problem is reported with "error" and the others are saved. When saved: ONE write of the config file, ONE config cache refresh, one audit entry per changed key. The config file must be writable (checked in a dryRun too). Admin only. Compare first with settings_diff.';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'settings' => ['type' => 'object', 'description' => 'The export payload exactly as settings_export returned it.'],
                'keys'     => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Setting keys or group names to apply (contact_columns, campaign_prefixes, segment_prefixes, prefixes, or the P4 groups sender, locale_time, import_export, patches_flags, unsubscribe). Omit for every key in the payload.'],
                'modes'    => ['type' => 'object', 'description' => 'Per key: replace (default) or merge (prefixes only; every other key is always replace). Example {"campaign_prefixes": "merge"}.'],
                'strict'   => ['type' => 'boolean', 'default' => false, 'description' => 'true: any problem on any key saves nothing.'],
                'dryRun'   => self::dryRunProperty(),
                'source'   => self::sourceProperty(),
            ],
            'required'             => ['settings'],
            'additionalProperties' => false,
        ];
    }

    public function call(array $args): array
    {
        if ($bad = $this->unknownArgs($args, ['settings', 'keys', 'modes', 'strict', 'dryRun', 'source'])) {
            return $this->error($bad);
        }
        $dryRun = $this->dryRun($args);
        $keys   = $args['keys'] ?? null;
        $modes  = $args['modes'] ?? [];
        $strict = $args['strict'] ?? false;
        if (!is_array($args['settings'] ?? null) || (null !== $keys && !is_array($keys)) || !is_array($modes) || !is_bool($strict) || null === $dryRun) {
            return $this->error('"settings" must be the export payload; keys a list of strings; modes an object {key: replace|merge}; strict and dryRun booleans.');
        }

        return $this->write(fn (): array => $this->replicator->replicate($args['settings'], null === $keys ? null : array_values(array_map('strval', $keys)), $modes, $strict, $dryRun, (string) ($args['source'] ?? ''), true));
    }
}
