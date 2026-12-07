<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Service\Glossary;

use Doctrine\DBAL\Connection;

/** The single mcp_glossary_state row: when the glossary was built and whether something changed since. Writes here only flag or record. */
class GlossaryState
{
    public function __construct(private Connection $db, private ?string $tablePrefix = null)
    {
    }

    /** Something the glossary is built from changed: the next build is due. Cheap; never builds. */
    public function markStale(): void
    {
        $this->db->executeStatement(sprintf(
            'INSERT INTO %1$s (id, stale, stale_since, stale_version) VALUES (1, 1, NOW(), 1) ON DUPLICATE KEY UPDATE stale_since = IF(stale = 1, stale_since, VALUES(stale_since)), stale = 1, stale_version = stale_version + 1',
            $this->table()
        ));
    }

    /** The change counter markStale() bumps. Read it before reading the sources, hand it to markBuilt(). */
    public function version(): int
    {
        return (int) $this->db->fetchOne(sprintf('SELECT stale_version FROM %s WHERE id = 1', $this->table()));
    }

    /**
     * @return array{builtAt: ?string, builtBy: ?string, stale: bool, staleSince: ?string, entryCount: int, missingCount: int, sourceHash: ?string}
     */
    public function get(): array
    {
        $row = $this->db->fetchAssociative(sprintf('SELECT * FROM %s WHERE id = 1', $this->table()));
        if (!is_array($row)) {
            // Never built (or the row is gone): stale.
            return ['builtAt' => null, 'builtBy' => null, 'stale' => true, 'staleSince' => null, 'entryCount' => 0, 'missingCount' => 0, 'sourceHash' => null];
        }

        return [
            'builtAt'      => null === $row['built_at'] ? null : (string) $row['built_at'],
            'builtBy'      => null === $row['built_by'] ? null : (string) $row['built_by'],
            'stale'        => null === $row['built_at'] || (bool) $row['stale'],
            'staleSince'   => null === $row['stale_since'] ? null : (string) $row['stale_since'],
            'entryCount'   => (int) $row['entry_count'],
            'missingCount' => (int) $row['missing_count'],
            'sourceHash'   => null === $row['source_hash'] ? null : (string) $row['source_hash'],
        ];
    }

    /**
     * Records a finished build. Call inside the build transaction. $seenVersion = version() read before the sources were read:
     * if markStale() ran since, the build may have missed that change, so the flag stays stale.
     */
    public function markBuilt(string $builtBy, int $entryCount, int $missingCount, string $sourceHash, int $seenVersion): void
    {
        $this->db->executeStatement(sprintf(
            'INSERT IGNORE INTO %s (id, stale, stale_since) VALUES (1, 1, NOW())',
            $this->table()
        ));
        $this->db->executeStatement(sprintf(
            'UPDATE %1$s SET built_at = NOW(), built_by = :by, entry_count = :entries, missing_count = :missing, source_hash = :hash, stale = IF(stale_version = :seen, 0, 1), stale_since = IF(stale_version = :seen, NULL, stale_since) WHERE id = 1',
            $this->table()
        ), ['by' => $builtBy, 'entries' => $entryCount, 'missing' => $missingCount, 'hash' => $sourceHash, 'seen' => $seenVersion]);
    }

    private function table(): string
    {
        return ($this->tablePrefix ?? '').'mcp_glossary_state';
    }
}
