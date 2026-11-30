<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Service\Settings;

use MauticPlugin\MauticMcpBundle\Exception\SettingsException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Replicates settings from an export payload (SettingsReader::export, format mautic.settings.v1) onto this instance, one setting key at a
 * time: "keys" narrows what is compared/applied (keys or group names; none = every key present in the payload, which is already as granular
 * as the export was). The diff is the same report as an apply dryRun (it saves nothing and does not need the config file writable); the
 * apply plans every key with SettingsWriter::plan and then saves them all with ONE write and ONE config cache refresh. strict: any problem
 * on any key (unknown column alias, key not allowed, plugin missing...) aborts with nothing saved. Not strict: a key that cannot be planned
 * is reported with "error" and skipped; the others are saved. Admin only: callers check that first.
 */
class SettingsReplicator
{
    public function __construct(private SettingsCatalog $catalog, private SettingsWriter $writer)
    {
    }

    /**
     * @param array<mixed>         $payload export payload {format?, instance?, exportedAt?, settings{key: value}}
     * @param string[]|null        $names   keys or groups to replicate; null = every key in the payload
     * @param array<string, mixed> $modes   per key: replace|merge; a key without mode uses the catalog default
     *
     * @return array<string, mixed> {dryRun, strict, saved, source, results[{key, mode, changed, before, after, diff, warnings, error?}], skipped[{key, reason}]}
     *
     * @throws SettingsException bad payload, a named key missing from the payload, strict with any problem, file not writable or write failed
     */
    public function replicate(array $payload, ?array $names, array $modes, bool $strict, bool $dryRun, string $source, bool $write): array
    {
        $settings = $payload['settings'] ?? null;
        if (!is_array($settings) || [] === $settings || array_is_list($settings)) {
            throw new SettingsException('"settings" must be the export payload object {key: value}, with at least one key.', Response::HTTP_BAD_REQUEST);
        }
        if (isset($payload['format']) && SettingsReader::FORMAT !== $payload['format']) {
            throw new SettingsException('Unknown payload format "'.(is_scalar($payload['format']) ? $payload['format'] : gettype($payload['format'])).'": expected '.SettingsReader::FORMAT.'.', Response::HTTP_BAD_REQUEST);
        }

        $skipped = [];
        $keys    = $this->keysToReplicate($settings, $names, $skipped);
        foreach (array_diff(array_keys($modes), $keys) as $stray) {
            throw new SettingsException('mode given for "'.$stray.'", which is not being replicated.', Response::HTTP_BAD_REQUEST);
        }

        $results = [];
        $changes = [];
        foreach ($keys as $key) {
            $mode = (string) ($modes[$key] ?? $this->catalog->defaultMode($key));
            try {
                if (!$this->catalog->isAvailable($key)) {
                    throw new SettingsException('Setting "'.$key.'" needs a plugin that is not installed here.', Response::HTTP_UNPROCESSABLE_ENTITY);
                }
                if (!$this->catalog->isScalar($key) && !is_array($settings[$key])) {
                    throw new SettingsException($key.' must be a list of strings.', Response::HTTP_UNPROCESSABLE_ENTITY);
                }
                $plan = $this->writer->plan($key, $settings[$key], $mode, $strict);
                $changes[$key] = ['before' => $plan['before'], 'after' => $plan['after']];
                $results[] = ['key' => $key, 'mode' => $mode, 'changed' => $plan['before'] !== $plan['after']] + $plan + ['diff' => $this->writer->diff($plan['before'], $plan['after'])];
            } catch (SettingsException $e) {
                if ($strict) {
                    throw new SettingsException('strict: nothing saved. '.$key.': '.$e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
                }
                $results[] = ['key' => $key, 'mode' => $mode, 'changed' => false, 'error' => $e->getMessage()];
            }
        }

        $written = [];
        if ($write) {
            // Not writable is reported even in a dryRun, as the single-key writes do.
            $this->writer->assertWritable();
            $written = $dryRun ? [] : $this->writer->saveAll($changes, $source);
        }

        return ['dryRun' => $dryRun, 'strict' => $strict, 'saved' => [] !== $written, 'written' => $written, 'source' => $source, 'results' => $results, 'skipped' => $skipped];
    }

    /**
     * @param array<mixed>                          $settings
     * @param string[]|null                         $names
     * @param array<int, array{key: string, reason: string}> $skipped
     *
     * @return string[]
     */
    private function keysToReplicate(array $settings, ?array $names, array &$skipped): array
    {
        if ([] === $names) {
            throw new SettingsException('keys is empty; omit it to apply every key', Response::HTTP_BAD_REQUEST);
        }
        if (null === $names) {
            $keys = [];
            foreach (array_keys($settings) as $key) {
                if ($this->catalog->has((string) $key)) {
                    $keys[] = (string) $key;
                } else {
                    $skipped[] = ['key' => (string) $key, 'reason' => 'not in the allowlist'];
                }
            }
            if ([] === $keys) {
                throw new SettingsException('The payload has no allowlisted setting. Allowed keys: '.implode(', ', $this->catalog->keys()).'.', Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            return $keys;
        }

        $resolved = $this->catalog->resolve($names);
        if ([] !== $resolved['unknown']) {
            throw new SettingsException('Not in the allowlist: '.implode(', ', $resolved['unknown']).'. Allowed keys: '.implode(', ', $this->catalog->keys()).'.', Response::HTTP_BAD_REQUEST);
        }
        $absent = array_values(array_filter($resolved['keys'], static fn (string $k): bool => !array_key_exists($k, $settings)));
        if ([] !== $absent) {
            throw new SettingsException('The payload does not carry: '.implode(', ', $absent).'. Export it from the reference instance first.', Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $resolved['keys'];
    }
}
