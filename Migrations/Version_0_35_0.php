<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Mautic\IntegrationsBundle\Migration\AbstractMigration;

/**
 * The field descriptions and the built AI glossary: mcp_field_description (what each field means, written by people), mcp_glossary_term
 * (free business terms), mcp_glossary_entry (the built glossary the AI reads), mcp_glossary_state (one row: when it was built, stale or not).
 */
class Version_0_35_0 extends AbstractMigration
{
    private const OPTIONS = 'DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB';

    protected function isApplicable(Schema $schema): bool
    {
        return !$schema->hasTable($this->concatPrefix('mcp_glossary_state'));
    }

    protected function up(): void
    {
        $this->addSql(sprintf(
            'CREATE TABLE IF NOT EXISTS %1$s (id INT AUTO_INCREMENT NOT NULL, object VARCHAR(16) NOT NULL, custom_object_alias VARCHAR(191) DEFAULT \'\' NOT NULL, alias VARCHAR(191) NOT NULL, description TEXT NOT NULL, updated_at DATETIME NOT NULL, updated_by VARCHAR(190) DEFAULT NULL, UNIQUE INDEX mcp_field_description_uniq (object, custom_object_alias, alias), PRIMARY KEY(id)) %2$s',
            $this->concatPrefix('mcp_field_description'),
            self::OPTIONS
        ));
        $this->addSql(sprintf(
            'CREATE TABLE IF NOT EXISTS %1$s (id INT AUTO_INCREMENT NOT NULL, term VARCHAR(191) NOT NULL, definition TEXT NOT NULL, related LONGTEXT DEFAULT NULL, updated_at DATETIME NOT NULL, updated_by VARCHAR(190) DEFAULT NULL, UNIQUE INDEX mcp_glossary_term_uniq (term), PRIMARY KEY(id)) %2$s',
            $this->concatPrefix('mcp_glossary_term'),
            self::OPTIONS
        ));
        $this->addSql(sprintf(
            'CREATE TABLE IF NOT EXISTS %1$s (id INT AUTO_INCREMENT NOT NULL, kind VARCHAR(8) NOT NULL, term VARCHAR(255) NOT NULL, term_norm VARCHAR(255) NOT NULL, object VARCHAR(16) DEFAULT \'\' NOT NULL, custom_object_alias VARCHAR(191) DEFAULT \'\' NOT NULL, alias VARCHAR(191) DEFAULT \'\' NOT NULL, label VARCHAR(255) DEFAULT \'\' NOT NULL, meaning TEXT DEFAULT NULL, field_type VARCHAR(64) DEFAULT NULL, field_values LONGTEXT DEFAULT NULL, synonyms LONGTEXT DEFAULT NULL, missing TINYINT(1) DEFAULT 0 NOT NULL, built_at DATETIME NOT NULL, INDEX mcp_glossary_entry_term_idx (term_norm), INDEX mcp_glossary_entry_field_idx (object, custom_object_alias, alias), PRIMARY KEY(id)) %2$s',
            $this->concatPrefix('mcp_glossary_entry'),
            self::OPTIONS
        ));
        $this->addSql(sprintf(
            'CREATE TABLE IF NOT EXISTS %1$s (id SMALLINT NOT NULL, built_at DATETIME DEFAULT NULL, built_by VARCHAR(190) DEFAULT NULL, stale TINYINT(1) DEFAULT 1 NOT NULL, stale_since DATETIME DEFAULT NULL, stale_version INT UNSIGNED DEFAULT 0 NOT NULL, entry_count INT DEFAULT 0 NOT NULL, missing_count INT DEFAULT 0 NOT NULL, source_hash CHAR(40) DEFAULT NULL, PRIMARY KEY(id)) %2$s',
            $this->concatPrefix('mcp_glossary_state'),
            self::OPTIONS
        ));
        // Never built: stale from the start.
        $this->addSql(sprintf('INSERT IGNORE INTO %s (id, stale, stale_since) VALUES (1, 1, NOW())', $this->concatPrefix('mcp_glossary_state')));
    }
}
