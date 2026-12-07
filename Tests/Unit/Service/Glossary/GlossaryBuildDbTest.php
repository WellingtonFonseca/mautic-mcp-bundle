<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Service\Glossary;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use MauticPlugin\MauticMcpBundle\Service\Glossary\FieldDescriptionStore;
use MauticPlugin\MauticMcpBundle\Service\Glossary\GlossaryBuilder;
use MauticPlugin\MauticMcpBundle\Service\Glossary\GlossaryReader;
use MauticPlugin\MauticMcpBundle\Service\Glossary\GlossaryState;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Real MySQL (the stack's DB) with throwaway tables under the prefix `tglossbuild_`: the stale/version race
 * and the build output are SQL behavior, a mocked Connection would prove nothing.
 */
#[Group('area:mcp')]
#[Group('risk:DADOS')]
class GlossaryBuildDbTest extends TestCase
{
    private const PREFIX = 'tglossbuild_';
    private const TABLES = ['lead_fields', 'mcp_field_description', 'mcp_glossary_term', 'mcp_glossary_entry', 'mcp_glossary_state'];

    private Connection $db;
    private GlossaryState $state;
    private FieldDescriptionStore $store;
    private GlossaryBuilder $builder;

    protected function setUp(): void
    {
        $this->db = DriverManager::getConnection([
            'driver'   => 'pdo_mysql',
            'host'     => (string) getenv('MAUTIC_DB_HOST'),
            'port'     => (int) (getenv('MAUTIC_DB_PORT') ?: 3306),
            'user'     => (string) getenv('MAUTIC_DB_USER'),
            'password' => (string) getenv('MAUTIC_DB_PASSWORD'),
            'dbname'   => (string) getenv('MAUTIC_DB_DATABASE'),
            'charset'  => 'utf8mb4',
        ]);
        $this->dropTables();
        $p = self::PREFIX;
        $this->db->executeStatement("CREATE TABLE {$p}lead_fields (id INT AUTO_INCREMENT PRIMARY KEY, object VARCHAR(16), alias VARCHAR(191), label VARCHAR(255), type VARCHAR(50), properties LONGTEXT, field_order INT DEFAULT 0)");
        $this->db->executeStatement("CREATE TABLE {$p}mcp_field_description (id INT AUTO_INCREMENT PRIMARY KEY, object VARCHAR(16) NOT NULL, custom_object_alias VARCHAR(191) NOT NULL DEFAULT '', alias VARCHAR(191) NOT NULL, description TEXT NOT NULL, updated_at DATETIME NOT NULL, updated_by VARCHAR(190) DEFAULT NULL, UNIQUE KEY u (object, custom_object_alias, alias))");
        $this->db->executeStatement("CREATE TABLE {$p}mcp_glossary_term (id INT AUTO_INCREMENT PRIMARY KEY, term VARCHAR(191) NOT NULL, definition TEXT NOT NULL, related LONGTEXT DEFAULT NULL, updated_at DATETIME NOT NULL, updated_by VARCHAR(190) DEFAULT NULL, UNIQUE KEY u (term))");
        $this->db->executeStatement("CREATE TABLE {$p}mcp_glossary_entry (id INT AUTO_INCREMENT PRIMARY KEY, kind VARCHAR(8) NOT NULL, term VARCHAR(255) NOT NULL, term_norm VARCHAR(255) NOT NULL, object VARCHAR(16) NOT NULL DEFAULT '', custom_object_alias VARCHAR(191) NOT NULL DEFAULT '', alias VARCHAR(191) NOT NULL DEFAULT '', label VARCHAR(255) NOT NULL DEFAULT '', meaning TEXT DEFAULT NULL, field_type VARCHAR(64) DEFAULT NULL, field_values LONGTEXT DEFAULT NULL, synonyms LONGTEXT DEFAULT NULL, missing TINYINT(1) NOT NULL DEFAULT 0, built_at DATETIME NOT NULL)");
        $this->db->executeStatement("CREATE TABLE {$p}mcp_glossary_state (id SMALLINT NOT NULL PRIMARY KEY, built_at DATETIME DEFAULT NULL, built_by VARCHAR(190) DEFAULT NULL, stale TINYINT(1) NOT NULL DEFAULT 1, stale_since DATETIME DEFAULT NULL, stale_version INT UNSIGNED NOT NULL DEFAULT 0, entry_count INT NOT NULL DEFAULT 0, missing_count INT NOT NULL DEFAULT 0, source_hash CHAR(40) DEFAULT NULL)");
        $this->db->executeStatement("INSERT INTO {$p}mcp_glossary_state (id, stale, stale_since) VALUES (1, 1, NOW())");
        $this->db->insert($p.'lead_fields', ['object' => 'lead', 'alias' => 'enro_status', 'label' => 'Status', 'type' => 'select', 'properties' => json_encode(['list' => [['label' => 'Ativo', 'value' => 'active'], ['label' => 'Inativo', 'value' => 'inactive']]])]);
        $this->db->insert($p.'lead_fields', ['object' => 'lead', 'alias' => 'nickname', 'label' => 'Nickname', 'type' => 'text', 'properties' => '{}']);

        $this->state   = new GlossaryState($this->db, $p);
        $this->store   = new FieldDescriptionStore($this->db, $this->state, $p);
        $this->builder = new GlossaryBuilder($this->db, $this->store, $this->state, $p);
    }

    protected function tearDown(): void
    {
        $this->dropTables();
    }

    private function dropTables(): void
    {
        foreach (self::TABLES as $t) {
            $this->db->executeStatement('DROP TABLE IF EXISTS '.self::PREFIX.$t);
        }
    }

    public function testBuildClearsStaleAndCountsFieldsWithoutDescription(): void
    {
        $this->store->upsert('lead', '', 'enro_status', 'Enrollment status of the student', 'glossary-build-db');
        self::assertTrue($this->state->get()['stale']);

        $report = $this->builder->build('test');

        self::assertSame(2, $report['fieldCount']);
        self::assertSame(1, $report['missingCount'], 'nickname has no description');
        self::assertFalse($this->state->get()['stale']);
        self::assertSame('test', $this->state->get()['builtBy']);
        $entries = (new GlossaryReader($this->db, $this->state, self::PREFIX))->search(['missingOnly' => true])['entries'];
        self::assertSame(['nickname'], array_column($entries, 'alias'));
    }

    public function testMarkStaleBetweenVersionAndMarkBuiltKeepsStale(): void
    {
        $this->builder->build('test');
        self::assertFalse($this->state->get()['stale']);

        $seen = $this->state->version();
        $this->state->markStale(); // a description saved while the build reads its sources
        $this->state->markBuilt('test', 0, 0, str_repeat('a', 40), $seen);

        self::assertTrue($this->state->get()['stale'], 'the build may have missed that change');
        self::assertNotNull($this->state->get()['staleSince']);
    }

    public function testDescriptionSavedDuringBuildKeepsGlossaryStale(): void
    {
        $state = $this->state;
        $store = new class($this->db, $state, self::PREFIX) extends FieldDescriptionStore {
            public ?GlossaryState $during = null;

            public function getAll(): array
            {
                $rows = parent::getAll();
                $this->during?->markStale(); // concurrent save after version() was read
                return $rows;
            }
        };
        $store->during = $state;
        (new GlossaryBuilder($this->db, $store, $state, self::PREFIX))->build('test');

        self::assertTrue($state->get()['stale']);
        // The next build, with no change in between, clears it.
        $this->builder->build('test');
        self::assertFalse($state->get()['stale']);
    }

    public function testMarkBuiltWithCurrentVersionClearsStale(): void
    {
        $this->state->markStale();
        $this->state->markBuilt('test', 1, 0, str_repeat('b', 40), $this->state->version());

        self::assertFalse($this->state->get()['stale']);
        self::assertNull($this->state->get()['staleSince']);
    }
}
