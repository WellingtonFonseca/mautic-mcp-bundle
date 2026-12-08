<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Service\Glossary;

use Doctrine\DBAL\Connection;

/**
 * Writes the "description" of Custom Object fields that are already saved: the REST write of a definition (PUT .../definition, directly or
 * replayed from a confirmation key) saves nothing for a field that exists, so no post-save event carries the text.
 */
class CustomObjectDescriptionWriter
{
    public function __construct(private FieldDescriptionStore $store, private Connection $db, private ?string $tablePrefix = null)
    {
    }

    /**
     * @param mixed $definition the definition JSON (array) or its text
     *
     * @return array<string, string> field alias => description, for the fields of "customFields" that carry a text
     */
    public function fromDefinition(mixed $definition): array
    {
        if (is_string($definition)) {
            $definition = json_decode($definition, true);
        }
        $out = [];
        foreach (is_array($definition) && is_array($definition['customFields'] ?? null) ? $definition['customFields'] : [] as $field) {
            if (is_array($field) && is_string($field['alias'] ?? null) && is_string($field['description'] ?? null)) {
                $out[$field['alias']] = $field['description'];
            }
        }

        return $out;
    }

    /**
     * Saves each text for the fields of the object that exist now; an alias with no field is skipped.
     *
     * @param array<string, string> $descriptions field alias => description
     */
    public function writeExisting(string $objectAlias, array $descriptions): void
    {
        if ([] === $descriptions) {
            return;
        }
        $existing = array_map('strval', $this->db->fetchFirstColumn(
            sprintf('SELECT f.alias FROM %1$scustom_field f JOIN %1$scustom_object o ON o.id = f.custom_object_id WHERE o.alias = :a', $this->tablePrefix ?? ''),
            ['a' => $objectAlias]
        ));
        foreach ($descriptions as $alias => $text) {
            if (in_array((string) $alias, $existing, true)) {
                $this->store->upsert('custom_object', $objectAlias, (string) $alias, $text);
            }
        }
    }

    /**
     * @return array{id: int, createdBy: ?int}|null the Custom Object with that alias; null when it does not exist (or the plugin tables are absent)
     */
    public function findObject(string $objectAlias): ?array
    {
        try {
            $row = $this->db->fetchAssociative(sprintf('SELECT id, created_by FROM %scustom_object WHERE alias = :a', $this->tablePrefix ?? ''), ['a' => $objectAlias]);
        } catch (\Throwable) {
            return null;
        }

        return false === $row ? null : ['id' => (int) $row['id'], 'createdBy' => null === $row['created_by'] ? null : (int) $row['created_by']];
    }

    public function fieldExists(string $objectAlias, string $fieldAlias): bool
    {
        return (bool) $this->db->fetchOne(
            sprintf('SELECT 1 FROM %1$scustom_field f JOIN %1$scustom_object o ON o.id = f.custom_object_id WHERE o.alias = :o AND f.alias = :f', $this->tablePrefix ?? ''),
            ['o' => $objectAlias, 'f' => $fieldAlias]
        );
    }

    public function read(string $objectAlias, string $fieldAlias): string
    {
        return trim((string) $this->store->get('custom_object', $objectAlias, $fieldAlias));
    }

    public function write(string $objectAlias, string $fieldAlias, string $text): void
    {
        $this->store->upsert('custom_object', $objectAlias, $fieldAlias, $text);
    }
}
