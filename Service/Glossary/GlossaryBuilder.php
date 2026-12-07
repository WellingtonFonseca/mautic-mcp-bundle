<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Service\Glossary;

use Doctrine\DBAL\Connection;

/**
 * Builds the glossary the AI reads (mcp_glossary_entry) from the live fields, their descriptions (FieldDescriptionStore) and the free
 * terms (mcp_glossary_term). Everything is loaded in bulk (no query per field) and rewritten in ONE transaction, so a reader never sees a
 * half-built glossary. Custom Object fields are included only when the plugin and its tables exist.
 *
 * Entries: one "field" per field (term = label, meaning = description, values = options); one "option" per option whose label differs from
 * its value, that the description mentions, or that a free term points at (so "ativo" finds enro_status = active); one "term" per free
 * term. A field without description is built with missing = 1 and no meaning. Rows without a live field are ignored.
 */
class GlossaryBuilder
{
    private const CO_CLASS    = 'MauticPlugin\\CustomObjectsBundle\\Entity\\CustomObject';
    private const LIST_TYPES  = ['select', 'multiselect', 'boolean', 'lookup', 'radio_group', 'checkbox_group'];
    private const INSERT_SIZE = 100;

    public function __construct(
        private Connection $db,
        private FieldDescriptionStore $descriptions,
        private GlossaryState $state,
        private ?string $tablePrefix = null,
    ) {
    }

    /**
     * @return array{entryCount: int, missingCount: int, fieldCount: int, termCount: int, sourceHash: string}
     */
    public function build(string $builtBy = 'system', bool $dryRun = false): array
    {
        // Before reading any source: a description saved while we build bumps the counter, markBuilt() then keeps the glossary stale.
        $seenVersion = $this->state->version();
        $fields      = array_merge($this->coreFields(), $this->customObjectFields());
        $terms  = $this->terms();

        $described = [];
        foreach ($this->descriptions->getAll() as $row) {
            $described[$this->key($row['object'], $row['customObject'], $row['alias'])] = $row['description'];
        }

        // Free terms by the field (and option value) they point at.
        $synonyms = [];
        foreach ($terms as $term) {
            foreach ($term['related'] as $rel) {
                $synonyms[$this->key($this->objectKey((string) ($rel['object'] ?? '')), (string) ($rel['customObject'] ?? ''), (string) ($rel['alias'] ?? '')).(isset($rel['value']) ? "\0".$rel['value'] : '')][] = $term['term'];
            }
        }

        $entries = [];
        $missing = 0;
        foreach ($fields as $f) {
            $key         = $this->key($f['object'], $f['customObject'], $f['alias']);
            $description = $described[$key] ?? null;
            $isMissing   = null === $description || '' === $description;
            $missing += $isMissing ? 1 : 0;

            $entries[] = $this->entry('field', $f['label'], $f, $description, $f['options'], array_values(array_unique($synonyms[$key] ?? [])), $isMissing);

            foreach ($f['options'] as $option) {
                $optionSynonyms = array_values(array_unique($synonyms[$key."\0".$option['value']] ?? []));
                $mentioned      = null !== $description && '' !== $option['label'] && str_contains(mb_strtolower($description), mb_strtolower($option['label']));
                if ($option['label'] !== $option['value'] || $mentioned || [] !== $optionSynonyms) {
                    $entries[] = $this->entry('option', $option['label'], $f, $description, [$option], $optionSynonyms, false);
                }
            }
        }
        foreach ($terms as $term) {
            $entries[] = $this->entry('term', $term['term'], ['object' => '', 'customObject' => '', 'alias' => '', 'label' => $term['term'], 'type' => ''], $term['definition'], $term['related'], [], false);
        }

        $hash = sha1((string) json_encode([array_map(static fn (array $f): array => [$f['object'], $f['customObject'], $f['alias'], $f['label'], $f['options']], $fields), $described, $terms]));

        if ($dryRun) {
            return ['entryCount' => count($entries), 'missingCount' => $missing, 'fieldCount' => count($fields), 'termCount' => count($terms), 'sourceHash' => $hash];
        }

        $this->db->transactional(function () use ($entries, $builtBy, $missing, $hash, $seenVersion): void {
            $table = $this->table('mcp_glossary_entry');
            $this->db->executeStatement(sprintf('DELETE FROM %s', $table));
            foreach (array_chunk($entries, self::INSERT_SIZE) as $chunk) {
                $values = [];
                $params = [];
                foreach ($chunk as $e) {
                    $values[] = '(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())';
                    array_push($params, $e['kind'], $e['term'], $e['term_norm'], $e['object'], $e['custom_object_alias'], $e['alias'], $e['label'], $e['meaning'], $e['field_type'], $e['field_values'], $e['synonyms'], $e['missing']);
                }
                $this->db->executeStatement(
                    sprintf('INSERT INTO %s (kind, term, term_norm, object, custom_object_alias, alias, label, meaning, field_type, field_values, synonyms, missing, built_at) VALUES %s', $table, implode(', ', $values)),
                    $params
                );
            }
            $this->state->markBuilt($builtBy, count($entries), $missing, $hash, $seenVersion);
        });

        return ['entryCount' => count($entries), 'missingCount' => $missing, 'fieldCount' => count($fields), 'termCount' => count($terms), 'sourceHash' => $hash];
    }

    /**
     * @param array<string, mixed>                       $f
     * @param list<array{value: string, label: string}>|list<array<string, mixed>> $values
     * @param list<string>                               $synonyms
     *
     * @return array<string, mixed>
     */
    private function entry(string $kind, string $term, array $f, ?string $meaning, array $values, array $synonyms, bool $missing): array
    {
        return [
            'kind'                => $kind,
            'term'                => mb_substr($term, 0, 255),
            'term_norm'           => mb_substr(mb_strtolower(trim($term)), 0, 255),
            'object'              => (string) $f['object'],
            'custom_object_alias' => (string) $f['customObject'],
            'alias'               => (string) $f['alias'],
            'label'               => mb_substr((string) $f['label'], 0, 255),
            'meaning'             => $missing || '' === $meaning ? null : $meaning,
            'field_type'          => '' === (string) $f['type'] ? null : (string) $f['type'],
            'field_values'        => [] === $values ? null : (string) json_encode($values, JSON_UNESCAPED_UNICODE),
            'synonyms'            => [] === $synonyms ? null : (string) json_encode($synonyms, JSON_UNESCAPED_UNICODE),
            'missing'             => $missing ? 1 : 0,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function coreFields(): array
    {
        $out = [];
        foreach ($this->db->fetchAllAssociative(sprintf('SELECT object, alias, label, type, properties FROM %s WHERE object IN (\'lead\', \'company\') ORDER BY object, field_order, id', $this->table('lead_fields'))) as $row) {
            $properties = $this->decode($row['properties']);
            $type       = (string) $row['type'];
            $options    = 'boolean' === $type
                ? [['value' => '0', 'label' => (string) ($properties['no'] ?? 'No')], ['value' => '1', 'label' => (string) ($properties['yes'] ?? 'Yes')]]
                : $this->options($properties['list'] ?? ($properties['optionlist']['list'] ?? null), 'lookup' === $type);
            $out[] = [
                'object'       => (string) $row['object'],
                'customObject' => '',
                'alias'        => (string) $row['alias'],
                'label'        => (string) $row['label'],
                'type'         => $type,
                'options'      => in_array($type, self::LIST_TYPES, true) ? $options : [],
            ];
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function customObjectFields(): array
    {
        if (!class_exists(self::CO_CLASS) || !$this->db->createSchemaManager()->tablesExist([$this->table('custom_object'), $this->table('custom_field'), $this->table('custom_field_option')])) {
            return [];
        }

        $options = [];
        foreach ($this->db->fetchAllAssociative(sprintf('SELECT custom_field_id, value, label FROM %s ORDER BY custom_field_id, option_order, value', $this->table('custom_field_option'))) as $row) {
            $options[(int) $row['custom_field_id']][] = ['value' => (string) $row['value'], 'label' => (string) $row['label']];
        }

        $out = [];
        foreach ($this->db->fetchAllAssociative(sprintf('SELECT f.id, f.alias, f.label, f.type, o.alias AS object_alias FROM %s f INNER JOIN %s o ON o.id = f.custom_object_id ORDER BY o.alias, f.field_order, f.id', $this->table('custom_field'), $this->table('custom_object'))) as $row) {
            $out[] = [
                'object'       => 'custom_object',
                'customObject' => (string) $row['object_alias'],
                'alias'        => (string) $row['alias'],
                'label'        => (string) $row['label'],
                'type'         => (string) $row['type'],
                'options'      => $options[(int) $row['id']] ?? [],
            ];
        }

        return $out;
    }

    /**
     * @return list<array{term: string, definition: string, related: list<array<string, mixed>>}>
     */
    private function terms(): array
    {
        $out = [];
        foreach ($this->db->fetchAllAssociative(sprintf('SELECT term, definition, related FROM %s ORDER BY term', $this->table('mcp_glossary_term'))) as $row) {
            $related = json_decode((string) $row['related'], true);
            $out[]   = ['term' => (string) $row['term'], 'definition' => (string) $row['definition'], 'related' => is_array($related) ? array_values(array_filter($related, 'is_array')) : []];
        }

        return $out;
    }

    /**
     * The options of a core list field: [{label, value}], {value: label} or a plain list (lookup: values only).
     *
     * @return list<array{value: string, label: string}>
     */
    private function options(mixed $list, bool $plain): array
    {
        if (is_string($list)) {
            $list = '' === $list ? [] : explode('|', $list);
        }
        if (!is_array($list)) {
            return [];
        }
        $isList = array_is_list($list);
        $out    = [];
        foreach ($list as $key => $item) {
            if (is_array($item)) {
                $value = (string) ($item['value'] ?? $item['label'] ?? '');
                $label = (string) ($item['label'] ?? $value);
            } elseif (is_scalar($item)) {
                $value = $isList || $plain ? (string) $item : (string) $key;
                $label = (string) $item;
            } else {
                continue;
            }
            $out[] = ['value' => $value, 'label' => $label];
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(mixed $raw): array
    {
        if (!is_string($raw) || '' === $raw) {
            return [];
        }
        $value = json_decode($raw, true);
        if (!is_array($value)) {
            $value = @unserialize($raw, ['allowed_classes' => false]);
        }

        return is_array($value) ? $value : [];
    }

    private function objectKey(string $object): string
    {
        return 'contact' === $object ? 'lead' : $object;
    }

    private function key(string $object, string $customObject, string $alias): string
    {
        return $object."\0".$customObject."\0".$alias;
    }

    private function table(string $name): string
    {
        return ($this->tablePrefix ?? '').$name;
    }
}
