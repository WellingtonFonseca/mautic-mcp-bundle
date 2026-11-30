<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Service\Settings;

/**
 * The allowlist of Mautic settings the MCP can read (and, in later phases, write). Nothing outside it is ever exposed, so secrets
 * (db_*, secret_key, mailer_dsn, site_url...) cannot leak. Each key is its own unit, so "copy the column order" and "copy the prefixes"
 * are separate asks; a group only names keys that are asked together (prefixes = campaign_prefixes + segment_prefixes).
 *
 * Entry: type, group, requires (class that must exist, or null), default, mode (how a replication applies it by default: replace|merge), bundle (false = never in a default bundle, e.g. a sender that
 * differs per instance), validate (static check of the shape: returns the first problem or null).
 */
final class SettingsCatalog
{
    public const CONTACT_COLUMNS   = 'contact_columns';
    public const CAMPAIGN_PREFIXES = 'campaign_prefixes';
    public const SEGMENT_PREFIXES  = 'segment_prefixes';

    private const PATCHES_PREFIXES = 'MauticPlugin\\MauticPatchesBundle\\Service\\SegmentPrefixes';

    /** Class of the Patches plugin whose problem() validates the lines of each prefix key. */
    private const PREFIX_RULES = [
        self::CAMPAIGN_PREFIXES => 'MauticPlugin\\MauticPatchesBundle\\Service\\CampaignPrefixes',
        self::SEGMENT_PREFIXES  => self::PATCHES_PREFIXES,
    ];

    /**
     * @return array<string, array{type: string, group: string, requires: ?string, default: array<mixed>, bundle: bool, mode: string}>
     */
    private function entries(): array
    {
        return [
            self::CONTACT_COLUMNS => [
                'type' => 'string_list', 'group' => 'contact_columns', 'requires' => null,
                'default' => ['name', 'email', 'location', 'stage', 'points', 'last_active', 'id'], 'bundle' => true, 'mode' => 'replace',
            ],
            self::CAMPAIGN_PREFIXES => [
                'type' => 'string_list', 'group' => 'prefixes', 'requires' => self::PATCHES_PREFIXES, 'default' => [], 'bundle' => true, 'mode' => 'replace',
            ],
            self::SEGMENT_PREFIXES => [
                'type' => 'string_list', 'group' => 'prefixes', 'requires' => self::PATCHES_PREFIXES, 'default' => [], 'bundle' => true, 'mode' => 'replace',
            ],
        ];
    }

    /**
     * @return string[]
     */
    public function keys(): array
    {
        return array_keys($this->entries());
    }

    public function has(string $key): bool
    {
        return isset($this->entries()[$key]);
    }

    /**
     * @return array{type: string, group: string, requires: ?string, default: array<mixed>, bundle: bool, mode: string}
     */
    public function definition(string $key): array
    {
        return $this->entries()[$key] ?? throw new \InvalidArgumentException('Setting "'.$key.'" is not in the allowlist.');
    }

    /** How a replication applies this key when the caller names no mode. */
    public function defaultMode(string $key): string
    {
        return $this->definition($key)['mode'];
    }

    /** Whether the bundle this key needs is installed on this instance. */
    public function isAvailable(string $key): bool
    {
        $requires = $this->definition($key)['requires'];

        return null === $requires || class_exists($requires);
    }

    /**
     * The keys a default export carries: allowlisted, marked bundle, and available here.
     *
     * @return string[]
     */
    public function defaultBundleKeys(): array
    {
        return array_values(array_filter($this->keys(), fn (string $k): bool => $this->definition($k)['bundle'] && $this->isAvailable($k)));
    }

    /**
     * Turns a list of key or group names into keys (a group expands to its keys); unknown names are returned apart.
     *
     * @param string[] $names
     *
     * @return array{keys: string[], unknown: string[]}
     */
    public function resolve(array $names): array
    {
        $keys    = [];
        $unknown = [];
        foreach ($names as $name) {
            $name    = trim((string) $name);
            $matched = $this->has($name) ? [$name] : array_values(array_filter($this->keys(), fn (string $k): bool => $this->definition($k)['group'] === $name));
            if ([] === $matched) {
                $unknown[] = $name;
            }
            $keys = array_merge($keys, $matched);
        }

        return ['keys' => array_values(array_unique($keys)), 'unknown' => $unknown];
    }

    /**
     * Shape check of a value for a key (a list of non-empty strings; columns need at least one). The instance-specific checks (is this
     * column alias a field here, prefix rules of the Patches plugin) belong to the code that writes.
     *
     * @param mixed $value
     */
    public function shapeProblem(string $key, $value): ?string
    {
        if (!is_array($value) || !array_is_list($value)) {
            return $key.' must be a list of strings.';
        }
        foreach ($value as $item) {
            if (!is_string($item) || '' === trim($item)) {
                return $key.' must hold only non-empty strings.';
            }
        }

        return self::CONTACT_COLUMNS === $key && [] === $value ? 'contact_columns needs at least one column.' : null;
    }

    /**
     * What a write of this value would break, or null when it may be saved: the shape (see shapeProblem) and, for the prefix keys, the rules
     * of the Patches plugin (no space and no "|" in a prefix, none repeated). Whether a column alias is a field on this instance is the
     * writer's check (it needs the fields).
     *
     * @param mixed $value
     */
    public function writeProblem(string $key, $value): ?string
    {
        if (null !== $problem = $this->shapeProblem($key, $value)) {
            return $problem;
        }
        $class = self::PREFIX_RULES[$key] ?? null;
        if (null === $class || !class_exists($class)) {
            return null;
        }
        $problem = $class::problem($value);

        return null === $problem ? null : $key.' has a '.$problem.' prefix (a prefix has no space and no "|", and is not repeated).';
    }
}
