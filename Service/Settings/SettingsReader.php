<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Service\Settings;

use Doctrine\ORM\EntityManagerInterface;
use Mautic\CoreBundle\Helper\CoreParametersHelper;
use Mautic\LeadBundle\Services\ContactColumnsDictionary;
use MauticPlugin\MauticMcpBundle\Exception\SettingsException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reads the allowlisted settings (see SettingsCatalog). Read-only; used by the /api/settings routes and the settings_* tools.
 * Reading the settings is for an admin only, like the Configurações screen: callers check that first.
 */
class SettingsReader
{
    public const FORMAT = 'mautic.settings.v1';

    private const KINDS = [
        'campaign' => [SettingsCatalog::CAMPAIGN_PREFIXES, 'MauticPlugin\\MauticPatchesBundle\\Entity\\CampaignPrefixValue', 'MauticPlugin\\MauticPatchesBundle\\Service\\CampaignPrefixes'],
        'segment'  => [SettingsCatalog::SEGMENT_PREFIXES, 'MauticPlugin\\MauticPatchesBundle\\Entity\\SegmentPrefixValue', 'MauticPlugin\\MauticPatchesBundle\\Service\\SegmentPrefixes'],
    ];

    public function __construct(
        private SettingsCatalog $catalog,
        private CoreParametersHelper $params,
        private ContactColumnsDictionary $columnsDictionary,
        private EntityManagerInterface $em
    ) {
    }

    /**
     * @return array{columns: array<int, array{alias: string, label: ?string, known: bool}>, available: array<int, array{alias: string, label: string}>}
     */
    public function contactColumns(): array
    {
        $fields  = $this->columnsDictionary->getFields();
        $columns = [];
        foreach ($this->columnAliases() as $alias) {
            $columns[] = ['alias' => $alias, 'label' => isset($fields[$alias]) ? (string) $fields[$alias] : null, 'known' => isset($fields[$alias])];
        }
        $available = [];
        foreach ($fields as $alias => $label) {
            $available[] = ['alias' => (string) $alias, 'label' => (string) $label];
        }

        return ['columns' => $columns, 'available' => $available];
    }

    /**
     * @param string|null $kind campaign|segment, null = both
     *
     * @return array<string, array{prefixes: string[], usage: array<string, int>, unregisteredInUse: array<string, int>}>
     *
     * @throws SettingsException unknown kind, or the Patches plugin is not installed
     */
    public function prefixes(?string $kind = null): array
    {
        if (null !== $kind && !isset(self::KINDS[$kind])) {
            throw new SettingsException('kind must be campaign or segment.', Response::HTTP_BAD_REQUEST);
        }
        $out = [];
        foreach (null === $kind ? array_keys(self::KINDS) : [$kind] as $name) {
            $out[$name] = $this->kindPrefixes($name);
        }

        return $out;
    }

    /**
     * @param string[]|null $names setting keys or group names; null = the default bundle (every allowlisted key marked bundle and available here)
     *
     * @return array<string, mixed> format, instance, exportedAt, settings{key: value}, skipped[]
     *
     * @throws SettingsException unknown name, or a key asked by name whose plugin is missing
     */
    public function export(?array $names, string $instance = ''): array
    {
        $skipped = [];
        if (null === $names || [] === $names) {
            $keys = $this->catalog->defaultBundleKeys();
            foreach (array_diff($this->catalog->keys(), $keys) as $key) {
                $skipped[] = ['key' => $key, 'reason' => $this->catalog->isAvailable($key) ? 'not part of the default bundle' : 'plugin not installed'];
            }
        } else {
            $resolved = $this->catalog->resolve($names);
            if ([] !== $resolved['unknown']) {
                throw new SettingsException('Not in the allowlist: '.implode(', ', $resolved['unknown']).'. Allowed keys: '.implode(', ', $this->catalog->keys()).'.', Response::HTTP_BAD_REQUEST);
            }
            $keys = $resolved['keys'];
        }

        $settings = [];
        foreach ($keys as $key) {
            $settings[$key] = $this->value($key);
        }

        return ['format' => self::FORMAT, 'instance' => $instance, 'exportedAt' => gmdate('c'), 'settings' => $settings, 'skipped' => $skipped];
    }

    /**
     * The value of one allowlisted key, in the shape a later apply takes.
     *
     * @return string[]|string|int|bool|null a list for the list keys; the scalar itself (null = unset reply-to) for the scalar keys
     *
     * @throws SettingsException key not in the allowlist, or its plugin is not installed
     */
    public function value(string $key): array|string|int|bool|null
    {
        if (!$this->catalog->has($key)) {
            throw new SettingsException('Setting "'.$key.'" is not in the allowlist.', Response::HTTP_BAD_REQUEST);
        }
        if (!$this->catalog->isAvailable($key)) {
            throw new SettingsException('Setting "'.$key.'" needs a plugin that is not installed here.', Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($this->catalog->isScalar($key)) {
            return $this->scalarValue($key);
        }

        return SettingsCatalog::CONTACT_COLUMNS === $key ? $this->columnAliases() : $this->registeredPrefixes($key);
    }

    private function scalarValue(string $key): string|int|bool|null
    {
        $def   = $this->catalog->definition($key);
        $value = $this->params->get($key, $def['default']);

        return match ($def['type']) {
            'bool'  => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            'int'   => (int) $value,
            default => null === $value || ('' === $value && 'mailer_reply_to_email' === $key) ? null : (string) $value,
        };
    }

    /**
     * @return string[]
     */
    private function columnAliases(): array
    {
        $value = $this->params->get(SettingsCatalog::CONTACT_COLUMNS, $this->catalog->definition(SettingsCatalog::CONTACT_COLUMNS)['default']);

        return is_array($value) ? array_values(array_map('strval', $value)) : [];
    }

    /**
     * @return string[]
     */
    private function registeredPrefixes(string $key): array
    {
        $value = $this->params->get($key, []);
        $lines = is_array($value) ? $value : [];
        $class = SettingsCatalog::CAMPAIGN_PREFIXES === $key ? self::KINDS['campaign'][2] : self::KINDS['segment'][2];

        return $class::normalize($lines);
    }

    /**
     * @return array{prefixes: string[], usage: array<string, int>, unregisteredInUse: array<string, int>}
     */
    private function kindPrefixes(string $kind): array
    {
        [$key, $entity] = self::KINDS[$kind];
        $prefixes       = $this->value($key);
        $counts         = [];
        foreach ($this->em->createQuery('SELECT v.prefix AS prefix, COUNT(v.prefix) AS n FROM '.$entity.' v GROUP BY v.prefix')->getArrayResult() as $row) {
            $counts[(string) $row['prefix']] = (int) $row['n'];
        }
        $usage = [];
        foreach ($prefixes as $prefix) {
            $usage[$prefix] = $counts[$prefix] ?? 0;
        }

        return ['prefixes' => $prefixes, 'usage' => $usage, 'unregisteredInUse' => array_diff_key($counts, $usage)];
    }
}
