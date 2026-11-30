<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Settings;

class SettingsPrefixesSetTool extends AbstractSettingsWriteTool
{
    public function name(): string
    {
        return 'settings_prefixes_set';
    }

    public function description(): string
    {
        return 'WRITES the registered prefixes of campaigns or segments (setting campaign_prefixes / segment_prefixes of the Patches plugin, app/config/local.php). "kind" campaign|segment; "prefixes" the list; mode "replace" (default) makes the list equal to it (prefixes not in it are REMOVED from the list; campaigns/segments keep their prefix, and removed prefixes still in use are reported in warnings), "merge" only adds the new ones. A prefix has no space and no "|" and is not repeated. dryRun is true by default: it saves nothing and returns the report {before, after, diff{added, removed, moved}, warnings, saved}. The config file must be writable (checked in a dryRun too). When saved, the config cache is refreshed and an audit entry is written (POST /api/settings/prefixes). Admin only. Fails when the Patches plugin is not installed. Read the current value with settings_prefixes_get.';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'kind'     => ['type' => 'string', 'enum' => ['campaign', 'segment']],
                'prefixes' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'The prefixes, in typed order.'],
                'mode'     => ['type' => 'string', 'enum' => ['replace', 'merge'], 'default' => 'replace', 'description' => 'replace (default): the list becomes exactly "prefixes". merge: "prefixes" are added to the saved list.'],
                'dryRun'   => self::dryRunProperty(),
                'source'   => self::sourceProperty(),
            ],
            'required'             => ['kind', 'prefixes'],
            'additionalProperties' => false,
        ];
    }

    public function call(array $args): array
    {
        if ($bad = $this->unknownArgs($args, ['kind', 'prefixes', 'mode', 'dryRun', 'source'])) {
            return $this->error($bad);
        }
        $dryRun = $this->dryRun($args);
        if (!is_string($args['kind'] ?? null) || !is_array($args['prefixes'] ?? null) || null === $dryRun || !is_string($args['mode'] ?? 'replace')) {
            return $this->error('"kind" must be campaign or segment; "prefixes" a list of strings; mode a string; dryRun a boolean.');
        }

        return $this->write(fn (): array => $this->writer->setPrefixes($args['kind'], $args['prefixes'], (string) ($args['mode'] ?? 'replace'), $dryRun, (string) ($args['source'] ?? '')));
    }
}
