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
        $key = SettingsCatalog::CONTACT_COLUMNS;
        $this->assertWritable();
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

        return $this->commit($key, $this->reader->value($key), $after, $warnings, $dryRun, $source);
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
        if (!in_array($mode, ['replace', 'merge'], true)) {
            throw new SettingsException('mode must be replace or merge.', Response::HTTP_BAD_REQUEST);
        }
        $this->assertWritable();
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

        return $this->commit($key, $before, $after, $warnings, $dryRun, $source);
    }

    private function assertWritable(): void
    {
        if (!$this->configurator->isFileWritable()) {
            throw new SettingsException('The Mautic config file (app/config/local.php) is not writable: nothing can be saved.', Response::HTTP_SERVICE_UNAVAILABLE);
        }
    }

    /**
     * @param string[] $before
     * @param string[] $after
     * @param string[] $warnings
     *
     * @return array<string, mixed>
     */
    private function commit(string $key, array $before, array $after, array $warnings, bool $dryRun, string $source): array
    {
        $diff  = $this->diff($before, $after);
        $saved = false;
        if (!$dryRun && $before !== $after) {
            try {
                // local.php is a container parameter file: a literal "%" must be written as "%%" (the Config form does the same).
                $this->configurator->mergeParameters([$key => array_map(static fn (string $line): string => str_replace('%', '%%', $line), $after)]);
                $this->configurator->write();
            } catch (\RuntimeException $e) {
                throw new SettingsException('Could not write the config file: '.$e->getMessage(), Response::HTTP_INTERNAL_SERVER_ERROR);
            }
            $this->cacheHelper->refreshConfig();
            $this->auditLog->writeToLog([
                'bundle'    => 'config',
                'object'    => 'settings',
                'objectId'  => 0,
                'action'    => 'update',
                'details'   => ['key' => $key, 'source' => $source, 'added' => count($diff['added']), 'removed' => count($diff['removed']), 'moved' => count($diff['moved'])],
                'ipAddress' => '',
            ]);
            $saved = true;
        }

        return ['key' => $key, 'dryRun' => $dryRun, 'saved' => $saved, 'changed' => $before !== $after, 'before' => $before, 'after' => $after, 'diff' => $diff, 'warnings' => $warnings];
    }

    /**
     * @param string[] $before
     * @param string[] $after
     *
     * @return array{added: string[], removed: string[], moved: array<int, array{value: string, from: int, to: int}>}
     */
    private function diff(array $before, array $after): array
    {
        $moved = [];
        foreach ($after as $to => $value) {
            $from = array_search($value, $before, true);
            if (false !== $from && $from !== $to) {
                $moved[] = ['value' => $value, 'from' => $from, 'to' => $to];
            }
        }

        return ['added' => array_values(array_diff($after, $before)), 'removed' => array_values(array_diff($before, $after)), 'moved' => $moved];
    }
}
