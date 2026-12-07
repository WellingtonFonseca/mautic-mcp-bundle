<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Service\Glossary;

use Doctrine\DBAL\Connection;

/** Reads the BUILT glossary (mcp_glossary_entry) with the state of the build. Read only: it never builds, even when stale. */
class GlossaryReader
{
    public const DEFAULT_LIMIT = 50;
    public const MAX_LIMIT     = 200;

    public function __construct(private Connection $db, private GlossaryState $state, private ?string $tablePrefix = null)
    {
    }

    /**
     * @param array<string, mixed> $filters search, object (contact|company|custom_object), customObject (alias), missingOnly, limit, offset
     *
     * @return array<string, mixed>
     */
    public function search(array $filters): array
    {
        $where  = [];
        $params = [];

        $search = isset($filters['search']) && is_string($filters['search']) ? mb_strtolower(trim($filters['search'])) : '';
        if ('' !== $search) {
            $like = '%'.addcslashes($search, '\\%_').'%';
            $where[] = '(term_norm LIKE :s OR LOWER(alias) LIKE :s OR LOWER(label) LIKE :s OR LOWER(COALESCE(synonyms, \'\')) LIKE :s)';
            $params['s'] = $like;
        }
        $object = isset($filters['object']) && is_string($filters['object']) ? $filters['object'] : '';
        if ('' !== $object) {
            $where[]     = 'object = :o';
            $params['o'] = 'contact' === $object ? 'lead' : $object;
        }
        $customObject = isset($filters['customObject']) && is_string($filters['customObject']) ? trim($filters['customObject']) : '';
        if ('' !== $customObject) {
            $where[]     = 'custom_object_alias = :c';
            $params['c'] = $customObject;
        }
        if (isset($filters['missingOnly']) && true === $filters['missingOnly']) {
            $where[] = 'missing = 1';
        }

        $limit  = max(1, min(self::MAX_LIMIT, (int) ($filters['limit'] ?? self::DEFAULT_LIMIT)));
        $offset = max(0, (int) ($filters['offset'] ?? 0));
        $clause = [] === $where ? '' : ' WHERE '.implode(' AND ', $where);
        $table  = ($this->tablePrefix ?? '').'mcp_glossary_entry';

        $total = (int) $this->db->fetchOne(sprintf('SELECT COUNT(*) FROM %s%s', $table, $clause), $params);
        $rows  = $this->db->fetchAllAssociative(
            sprintf('SELECT * FROM %s%s ORDER BY term_norm, id LIMIT %d OFFSET %d', $table, $clause, $limit, $offset),
            $params
        );

        $state = $this->state->get();
        $out   = [
            'builtAt'      => $state['builtAt'],
            'stale'        => $state['stale'],
            'staleSince'   => $state['staleSince'],
            'missingCount' => $state['missingCount'],
            'total'        => $total,
            'limit'        => $limit,
            'offset'       => $offset,
            'entries'      => array_map($this->format(...), $rows),
        ];
        if (null === $state['builtAt']) {
            $out['hint'] = 'The glossary was never built: build it (POST /api/mcp/glossary/build or mautic:mcp:glossary:build).';
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function format(array $row): array
    {
        $entry = [
            'kind'     => (string) $row['kind'],
            'term'     => (string) $row['term'],
            'object'   => 'lead' === $row['object'] ? 'contact' : (string) $row['object'],
            'alias'    => (string) $row['alias'],
            'label'    => (string) $row['label'],
            'type'     => $row['field_type'],
            'meaning'  => $row['meaning'],
            'values'   => null === $row['field_values'] ? [] : (json_decode((string) $row['field_values'], true) ?: []),
            'synonyms' => null === $row['synonyms'] ? [] : (json_decode((string) $row['synonyms'], true) ?: []),
            'missing'  => (bool) $row['missing'],
        ];
        if ('' !== (string) $row['custom_object_alias']) {
            $entry['customObject'] = (string) $row['custom_object_alias'];
        }

        return $entry;
    }
}
