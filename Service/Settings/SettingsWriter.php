<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Service\Settings;

use Mautic\CoreBundle\Configurator\Configurator;
use Mautic\CoreBundle\Helper\CacheHelper;
use Mautic\CoreBundle\Model\AuditLogModel;
use MauticPlugin\MauticMcpBundle\Exception\SettingsException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Writes the allowlisted settings, one key per call (contact columns; campaign or segment prefixes), into app/config/local.php through
 * the core Configurator, as the Configurações screen does. Every call reports before, after, diff (added/removed/moved), warnings and
 * saved. dryRun saves nothing, but the file is still checked as writable. After a save the config cache is refreshed and an audit entry
 * is written. Writing is for an admin only: callers check that first.
 */
class SettingsWriter
{
    public function __construct(
        private SettingsCatalog $catalog,
        private SettingsReader $reader,
        private Configurator $configurator,
        private CacheHelper $cacheHelper,
        private AuditLogModel $auditLog
    ) {
    }

    /**
     * @param array<mixed> $columns field aliases, in the order the contact list shows them
     *
     * @return array<string, mixed>
     *
     * @throws SettingsException bad value, strict with unknown aliases, file not writable or write failed
     */
    public function setContactColumns(array $columns, bool $strict, bool $dryRun, string $source): array
    {
        $this->assertWritable();
        $plan = $this->planColumns($columns, $strict);

        return $this->commit(SettingsCatalog::CONTACT_COLUMNS, $plan['before'], $plan['after'], $plan['warnings'], $dryRun, $source);
    }

    /**
     * @param array<mixed> $prefixes
     *
     * @return array<string, mixed>
     *
     * @throws SettingsException bad kind/mode/value, Patches plugin missing, file not writable or write failed
     */
    public function setPrefixes(string $kind, array $prefixes, string $mode, bool $dryRun, string $source): array
    {
        $key = ['campaign' => SettingsCatalog::CAMPAIGN_PREFIXES, 'segment' => SettingsCatalog::SEGMENT_PREFIXES][$kind] ?? null;
        if (null === $key) {
            throw new SettingsException('kind must be campaign or segment.', Response::HTTP_BAD_REQUEST);
        }
        $this->assertWritable();
        $plan = $this->planPrefixes($key, $prefixes, $mode);

        return $this->commit($key, $plan['before'], $plan['after'], $plan['warnings'], $dryRun, $source);
    }

    /**
     * What writing $value to $key would do, without saving or touching the file (used by the replication diff). Same checks as the set calls.
     *
     * @param mixed $value
     *
     * @return array{before: mixed, after: mixed, warnings: string[]}
     *
     * @throws SettingsException bad value or mode, strict with unknown aliases, plugin missing
     */
    public function plan(string $key, mixed $value, string $mode, bool $strict): array
    {
        if ($this->catalog->isScalar($key)) {
            return $this->planScalar($key, $value, $mode);
        }

        return SettingsCatalog::CONTACT_COLUMNS === $key ? $this->planColumns($value, $strict, $mode) : $this->planPrefixes($key, $value, $mode);
    }

    /**
     * Saves several planned keys with ONE write of the config file and ONE config cache refresh, then one audit entry per changed key.
     * Keys whose value does not change are not written.
     *
     * @param array<string, array{before: mixed, after: mixed}> $changes
     *
     * @return string[] the keys that were written
     *
     * @throws SettingsException file not writable or write failed
     */
    public function saveAll(array $changes, string $source): array
    {
        $this->assertWritable();
        $changes = array_filter($changes, static fn (array $c): bool => $c['before'] !== $c['after']);
        if ([] === $changes) {
            return [];
        }
        try {
            $parameters = [];
            foreach ($changes as $key => $change) {
                // local.php is a container parameter file: a literal "%" must be written as "%%" (the Config form does the same).
                $parameters[$key] = is_array($change['after'])
                    ? array_map(static fn (string $line): string => str_replace('%', '%%', $line), $change['after'])
                    : (is_string($change['after']) ? str_replace('%', '%%', $change['after']) : $change['after']);
                if ('' === $parameters[$key]) {
                    $parameters[$key] = $this->emptyString();
                }
            }
            $this->configurator->mergeParameters($parameters);
            $this->configurator->write();
        } catch (\RuntimeException $e) {
            throw new SettingsException('Could not write the config file: '.$e->getMessage(), Response::HTTP_INTERNAL_SERVER_ERROR);
        }
        $this->cacheHelper->refreshConfig();
        foreach ($changes as $key => $change) {
            $this->audit($key, $this->diff($change['before'], $change['after']), $source);
        }

        return array_keys($changes);
    }

    /**
     * Configurator::render() drops values === '' from local.php, so an applied empty text would fall back to the default on the next read.
     * An object is not === '' and, with no type branch matching in render(), is printed as its string: this one prints a literal ''.
     */
    private function emptyString(): \Stringable
    {
        return new class() implements \Stringable {
            public function __toString(): string
            {
                return "''";
            }
        };
    }

    /**
     * One-value setting (sender, locale/time, import/export, flag): replace only; the value is checked by the catalog.
     *
     * @return array{before: mixed, after: mixed, warnings: string[]}
     */
    private function planScalar(string $key, mixed $value, string $mode): array
    {
        if ('replace' !== $mode) {
            throw new SettingsException($key.' only supports mode replace.', Response::HTTP_BAD_REQUEST);
        }
        if (null !== $problem = $this->catalog->writeProblem($key, $value)) {
            throw new SettingsException($problem, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return ['before' => $this->reader->value($key), 'after' => $value, 'warnings' => []];
    }

    /**
     * @param array<mixed> $columns
     *
     * @return array{before: string[], after: string[], warnings: string[]}
     */
    private function planColumns(array $columns, bool $strict, string $mode = 'replace'): array
    {
        $key = SettingsCatalog::CONTACT_COLUMNS;
        if ('replace' !== $mode) {
            throw new SettingsException('contact_columns only supports mode replace.', Response::HTTP_BAD_REQUEST);
        }
        if (null !== $problem = $this->catalog->writeProblem($key, $columns)) {
            throw new SettingsException($problem, Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $known    = array_column($this->reader->contactColumns()['available'], 'alias');
        $after    = [];
        $warnings = [];
        foreach (array_map('trim', $columns) as $alias) {
            if (!in_array($alias, $known, true)) {
                $warnings[] = 'Column "'.$alias.'" is not a contact field here: skipped.';
            } elseif (in_array($alias, $after, true)) {
                $warnings[] = 'Column "'.$alias.'" is repeated: kept once.';
            } else {
                $after[] = $alias;
            }
        }
        if ($strict && [] !== $warnings) {
            throw new SettingsException('strict: nothing saved. '.implode(' ', $warnings), Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if ([] === $after) {
            throw new SettingsException('None of the columns is a contact field here: nothing saved.', Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return ['before' => $this->reader->value($key), 'after' => $after, 'warnings' => $warnings];
    }

    /**
     * @param array<mixed> $prefixes
     *
     * @return array{before: string[], after: string[], warnings: string[]}
     */
    private function planPrefixes(string $key, array $prefixes, string $mode): array
    {
        if (!in_array($mode, ['replace', 'merge'], true)) {
            throw new SettingsException('mode must be replace or merge.', Response::HTTP_BAD_REQUEST);
        }
        $kind   = SettingsCatalog::CAMPAIGN_PREFIXES === $key ? 'campaign' : 'segment';
        $before = $this->reader->value($key);
        if (null !== $problem = $this->catalog->writeProblem($key, $prefixes)) {
            throw new SettingsException($problem, Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $prefixes = array_map('trim', $prefixes);
        $after    = 'merge' === $mode ? array_values(array_unique(array_merge($before, $prefixes))) : $prefixes;

        $warnings = [];
        $usage    = $this->reader->prefixes($kind)[$kind]['usage'];
        foreach (array_diff($before, $after) as $removed) {
            if (($usage[$removed] ?? 0) > 0) {
                $warnings[] = 'Prefix "'.$removed.'" was removed from the list but '.$usage[$removed].' '.$kind.'(s) still use it; they keep it.';
            }
        }

        return ['before' => $before, 'after' => $after, 'warnings' => $warnings];
    }

    /**
     * @throws SettingsException the config file is not writable
     */
    public function assertWritable(): void
    {
        if (!$this->configurator->isFileWritable()) {
            throw new SettingsException('The Mautic config file (app/config/local.php) is not writable: nothing can be saved.', Response::HTTP_SERVICE_UNAVAILABLE);
        }
    }

    /**
     * @param mixed    $before
     * @param mixed    $after
     * @param string[] $warnings
     *
     * @return array<string, mixed>
     */
    private function commit(string $key, mixed $before, mixed $after, array $warnings, bool $dryRun, string $source): array
    {
        $diff  = $this->diff($before, $after);
        $saved = [] !== (!$dryRun ? $this->saveAll([$key => ['before' => $before, 'after' => $after]], $source) : []);

        return ['key' => $key, 'dryRun' => $dryRun, 'saved' => $saved, 'changed' => $before !== $after, 'before' => $before, 'after' => $after, 'diff' => $diff, 'warnings' => $warnings];
    }

    /**
     * @param mixed $before
     * @param mixed $after
     *
     * @return array<string, mixed> lists: {added, removed, moved}; one-value settings: {from, to}
     */
    public function diff(mixed $before, mixed $after): array
    {
        if (!is_array($before) || !is_array($after)) {
            return ['from' => $before, 'to' => $after];
        }
        $moved = [];
        foreach ($after as $to => $value) {
            $from = array_search($value, $before, true);
            if (false !== $from && $from !== $to) {
                $moved[] = ['value' => $value, 'from' => $from, 'to' => $to];
            }
        }

        return ['added' => array_values(array_diff($after, $before)), 'removed' => array_values(array_diff($before, $after)), 'moved' => $moved];
    }

    /**
     * @param array<string, mixed> $diff
     */
    private function audit(string $key, array $diff, string $source): void
    {
        $this->auditLog->writeToLog([
            'bundle'    => 'config',
            'object'    => 'settings',
            'objectId'  => 0,
            'action'    => 'update',
            'details'   => ['key' => $key, 'source' => $source] + (isset($diff['added']) ? ['added' => count($diff['added']), 'removed' => count($diff['removed']), 'moved' => count($diff['moved'])] : ['from' => $diff['from'], 'to' => $diff['to']]),
            'ipAddress' => '',
        ]);
    }
}
