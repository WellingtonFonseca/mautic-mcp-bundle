<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Mautic\IntegrationsBundle\Migration\AbstractMigration;

/**
 * The dryRun confirmation keys (mcp_confirmations): one row per simulation waiting for the user's answer, deleted after 7 days.
 */
class Version_0_27_0 extends AbstractMigration
{
    private string $table = 'mcp_confirmations';

    protected function isApplicable(Schema $schema): bool
    {
        return !$schema->hasTable($this->concatPrefix($this->table));
    }

    protected function up(): void
    {
        $this->addSql(sprintf(
            'CREATE TABLE IF NOT EXISTS %1$s (id CHAR(36) NOT NULL, tool VARCHAR(190) NOT NULL, args MEDIUMTEXT NOT NULL, fingerprint CHAR(64) NOT NULL, user_id INT NOT NULL, client_id VARCHAR(190) DEFAULT NULL, channel VARCHAR(8) NOT NULL, created_at DATETIME NOT NULL, expires_at DATETIME NOT NULL, INDEX mcp_confirmations_expires_idx (expires_at), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB',
            $this->concatPrefix($this->table)
        ));
    }
}
