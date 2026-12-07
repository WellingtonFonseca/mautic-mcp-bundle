<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Service\Glossary;

use Doctrine\DBAL\Connection;

/**
 * Where the field descriptions live (mcp_field_description), for core contact/company fields and Custom Object fields alike:
 * one row per (object, custom object alias, field alias). Plain text, trimmed, at most 1000 characters; an empty text deletes the row.
 * Every write flags the glossary stale (GlossaryState); the glossary is rebuilt later, never here.
 */
class FieldDescriptionStore
{
    public const OBJECTS    = ['lead', 'company', 'custom_object'];
    public const MAX_LENGTH = 1000;

    /** @var array<string, string> key => pending text, see stage() */
    private array $staged = [];

    public function __construct(private Connection $db, private GlossaryState $state, private ?string $tablePrefix = null)
    {
    }

    public function get(string $object, string $customObjectAlias, string $alias): ?string
    {
        $text = $this->db->fetchOne(
            sprintf('SELECT description FROM %s WHERE object = :o AND custom_object_alias = :c AND alias = :a', $this->table()),
            ['o' => $object, 'c' => $customObjectAlias, 'a' => $alias]
        );

        return false === $text ? null : (string) $text;
    }

    /**
     * @return array<string, string> field alias => description, of one object (and one custom object)
     */
    public function getMany(string $object, string $customObjectAlias = ''): array
    {
        $out = [];
        foreach ($this->db->fetchAllAssociative(
            sprintf('SELECT alias, description FROM %s WHERE object = :o AND custom_object_alias = :c', $this->table()),
            ['o' => $object, 'c' => $customObjectAlias]
        ) as $row) {
            $out[(string) $row['alias']] = (string) $row['description'];
        }

        return $out;
    }

    /**
     * Every description (the glossary build loads them in one query).
     *
     * @return list<array{object: string, customObject: string, alias: string, description: string}>
     */
    public function getAll(): array
    {
        return array_map(static fn (array $r): array => [
            'object'       => (string) $r['object'],
            'customObject' => (string) $r['custom_object_alias'],
            'alias'        => (string) $r['alias'],
            'description'  => (string) $r['description'],
        ], $this->db->fetchAllAssociative(sprintf('SELECT object, custom_object_alias, alias, description FROM %s', $this->table())));
    }

    /** Saves the text (trimmed, cut at 1000 characters); an empty text deletes the row. */
    public function upsert(string $object, string $customObjectAlias, string $alias, string $description, ?string $updatedBy = null): void
    {
        $this->assertObject($object);
        $description = mb_substr(trim($description), 0, self::MAX_LENGTH);
        if ('' === $description) {
            $this->delete($object, $customObjectAlias, $alias);

            return;
        }
        $this->db->executeStatement(
            sprintf(
                'INSERT INTO %s (object, custom_object_alias, alias, description, updated_at, updated_by) VALUES (:o, :c, :a, :d, NOW(), :u) ON DUPLICATE KEY UPDATE description = VALUES(description), updated_at = VALUES(updated_at), updated_by = VALUES(updated_by)',
                $this->table()
            ),
            ['o' => $object, 'c' => $customObjectAlias, 'a' => $alias, 'd' => $description, 'u' => $updatedBy]
        );
        $this->state->markStale();
    }

    public function delete(string $object, string $customObjectAlias, string $alias): void
    {
        $this->db->executeStatement(
            sprintf('DELETE FROM %s WHERE object = :o AND custom_object_alias = :c AND alias = :a', $this->table()),
            ['o' => $object, 'c' => $customObjectAlias, 'a' => $alias]
        );
        $this->state->markStale();
    }

    public function deleteByCustomObject(string $customObjectAlias): void
    {
        $this->db->executeStatement(
            sprintf('DELETE FROM %s WHERE object = :o AND custom_object_alias = :c', $this->table()),
            ['o' => 'custom_object', 'c' => $customObjectAlias]
        );
        $this->state->markStale();
    }

    /** Deletes the rows of the custom object's fields that are no longer among $keepAliases. */
    public function deleteCustomObjectFieldsExcept(string $customObjectAlias, array $keepAliases): void
    {
        foreach (array_keys($this->getMany('custom_object', $customObjectAlias)) as $alias) {
            if (!in_array($alias, $keepAliases, true)) {
                $this->delete('custom_object', $customObjectAlias, $alias);
            }
        }
    }

    public function renameCustomObject(string $from, string $to): void
    {
        if ($from === $to) {
            return;
        }
        $this->db->executeStatement(
            sprintf('UPDATE %s SET custom_object_alias = :to WHERE object = :o AND custom_object_alias = :from', $this->table()),
            ['to' => $to, 'from' => $from, 'o' => 'custom_object']
        );
        $this->state->markStale();
    }

    /**
     * Keeps a description in memory until the field is saved (a new field has no alias or id before that): the form, the API, the
     * Patches import and the MCP tools all hand the text over here, and persistStaged() writes it on the field's post-save.
     */
    public function stage(string $object, string $customObjectAlias, string $alias, string $description): void
    {
        $this->staged[$this->key($object, $customObjectAlias, $alias)] = $description;
    }

    /** Writes the staged text of this field, if any. Returns whether there was one. */
    public function persistStaged(string $object, string $customObjectAlias, string $alias, ?string $updatedBy = null): bool
    {
        $key = $this->key($object, $customObjectAlias, $alias);
        if (!array_key_exists($key, $this->staged)) {
            return false;
        }
        $text = $this->staged[$key];
        unset($this->staged[$key]);
        $this->upsert($object, $customObjectAlias, $alias, $text, $updatedBy);

        return true;
    }

    private function key(string $object, string $customObjectAlias, string $alias): string
    {
        return $object."\0".$customObjectAlias."\0".$alias;
    }

    private function assertObject(string $object): void
    {
        if (!in_array($object, self::OBJECTS, true)) {
            throw new \InvalidArgumentException('"object" must be lead, company or custom_object.');
        }
    }

    private function table(): string
    {
        return ($this->tablePrefix ?? '').'mcp_field_description';
    }
}
