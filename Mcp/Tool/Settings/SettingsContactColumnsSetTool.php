<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Settings;

class SettingsContactColumnsSetTool extends AbstractSettingsWriteTool
{
    public function name(): string
    {
        return 'settings_contact_columns_set';
    }

    public function description(): string
    {
        return 'WRITES the setting contact_columns (app/config/local.php): the columns, and their order, of the contacts list. "columns" is the full new list of contact field aliases (it REPLACES the saved list; min 1). An alias that is not a contact field on this instance is skipped and reported in warnings; with strict true nothing is saved when any is unknown. dryRun is true by default: it saves nothing and returns the report {before, after, diff{added, removed, moved}, warnings, saved}. The config file must be writable (checked in a dryRun too). When saved, the config cache is refreshed and an audit entry is written (POST /api/settings/contact-columns). Admin only. Read the current value with settings_contact_columns_get.';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'columns' => ['type' => 'array', 'items' => ['type' => 'string'], 'minItems' => 1, 'description' => 'Contact field aliases in display order; replaces the saved list.'],
                'strict'  => ['type' => 'boolean', 'default' => false, 'description' => 'Default false: unknown aliases are skipped with a warning. true: any unknown alias saves nothing.'],
                'dryRun'  => self::dryRunProperty(),
                'source'  => self::sourceProperty(),
            ],
            'required'             => ['columns'],
            'additionalProperties' => false,
        ];
    }

    public function call(array $args): array
    {
        if ($bad = $this->unknownArgs($args, ['columns', 'strict', 'dryRun', 'source'])) {
            return $this->error($bad);
        }
        $dryRun = $this->dryRun($args);
        $strict = $args['strict'] ?? false;
        if (!is_array($args['columns'] ?? null) || null === $dryRun || !is_bool($strict)) {
            return $this->error('"columns" must be a list of strings; dryRun and strict booleans.');
        }

        return $this->write(fn (): array => $this->writer->setContactColumns($args['columns'], $strict, $dryRun, (string) ($args['source'] ?? '')));
    }
}
