<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Mcp\Tool;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use MauticPlugin\MauticMcpBundle\Controller\Api\GlossaryApiController;
use MauticPlugin\MauticMcpBundle\Mcp\JsonRpcServer;
use MauticPlugin\MauticMcpBundle\Mcp\PromptRegistry;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Glossary\GlossaryBuildTool;
use MauticPlugin\MauticMcpBundle\Mcp\ToolRegistry;
use MauticPlugin\MauticMcpBundle\Service\Glossary\FieldDescriptionStore;
use MauticPlugin\MauticMcpBundle\Service\Glossary\GlossaryBuilder;
use MauticPlugin\MauticMcpBundle\Service\Glossary\GlossaryReader;
use MauticPlugin\MauticMcpBundle\Service\Glossary\GlossaryState;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * glossary_build on real MySQL (throwaway tables `tglossbtool_`): dryRun default writes nothing, dryRun false rebuilds,
 * through the tool, /api/mcp JSON-RPC and the REST route.
 */
#[Group('area:mcp')]
#[Group('risk:DADOS')]
class GlossaryBuildToolDbTest extends TestCase
{
    private const PREFIX = 'tglossbtool_';
    private const TABLES = ['lead_fields', 'mcp_field_description', 'mcp_glossary_term', 'mcp_glossary_entry', 'mcp_glossary_state'];

    private Connection $db;
    private GlossaryState $state;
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
        $this->db->insert($p.'lead_fields', ['object' => 'lead', 'alias' => 'gbt_status', 'label' => 'Status', 'type' => 'text', 'properties' => '{}']);
        $this->db->insert($p.'lead_fields', ['object' => 'lead', 'alias' => 'gbt_nick', 'label' => 'Nick', 'type' => 'text', 'properties' => '{}']);

        $this->state = new GlossaryState($this->db, $p);
        (new FieldDescriptionStore($this->db, $this->state, $p))->upsert('lead', '', 'gbt_status', 'glossary-build-tool · status meaning', 'test');
        $this->builder = new GlossaryBuilder($this->db, new FieldDescriptionStore($this->db, $this->state, $p), $this->state, $p);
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

    private function tool(bool $granted = true): GlossaryBuildTool
    {
        $security = $this->createMock(CorePermissions::class);
        $security->method('isGranted')->willReturnCallback(static fn (string $p) => $granted && 'lead:fields:full' === $p);

        return new GlossaryBuildTool($security, $this->builder);
    }

    private function entryCount(): int
    {
        return (int) $this->db->fetchOne('SELECT COUNT(*) FROM '.self::PREFIX.'mcp_glossary_entry');
    }

    public function testEmptyArgsIsDryRunAndWritesNothing(): void
    {
        $r = $this->tool()->call([]);

        $this->assertFalse($r['isError']);
        $this->assertTrue($r['structuredContent']['dryRun']);
        $this->assertSame(2, $r['structuredContent']['fieldCount']);
        $this->assertSame(1, $r['structuredContent']['missingCount']);
        $this->assertSame(2, $r['structuredContent']['entryCount']);
        $this->assertSame(0, $this->entryCount(), 'dry run must not write entries');
        $this->assertTrue($this->state->get()['stale'], 'dry run must not clear the stale flag');
        $this->assertNull($this->state->get()['builtAt']);
    }

    public function testDryRunFalseRebuildsAndIsIdempotent(): void
    {
        $r = $this->tool()->call(['dryRun' => false]);

        $this->assertFalse($r['isError']);
        $this->assertFalse($r['structuredContent']['dryRun']);
        $this->assertSame(2, $this->entryCount());
        $this->assertFalse($this->state->get()['stale']);
        $this->assertSame('mcp', $this->state->get()['builtBy']);

        $again = $this->tool()->call(['dryRun' => false]);
        $this->assertSame($r['structuredContent']['entryCount'], $again['structuredContent']['entryCount']);
        $this->assertSame(2, $this->entryCount());
    }

    public function testNonBooleanDryRunIsAnErrorAndWritesNothing(): void
    {
        foreach (['false', 0, 'no', null] as $bad) {
            $r = $this->tool()->call(['dryRun' => $bad]);
            if (null === $bad) {
                // ?? treats null as "not sent": the safe default (dry run).
                $this->assertTrue($r['structuredContent']['dryRun']);
                continue;
            }
            $this->assertSame('dryRun must be a boolean.', $r['structuredContent']['error'] ?? $r['content'][0]['text']);
            $this->assertSame(0, $this->entryCount());
        }
    }

    public function testPermissionDeniedAndUnknownArgumentWriteNothing(): void
    {
        $denied = $this->tool(false)->call(['dryRun' => false]);
        $this->assertTrue($denied['isError']);
        $this->assertStringContainsString('lead:fields:full', $denied['content'][0]['text']);

        $unknown = $this->tool()->call(['dryRun' => false, 'force' => true]);
        $this->assertTrue($unknown['isError']);
        $this->assertSame(0, $this->entryCount());
    }

    public function testJsonRpcToolsCallEmptyIsDryRunAndDryRunFalseRebuilds(): void
    {
        $server = new JsonRpcServer(new ToolRegistry([$this->tool()]), new PromptRegistry([]), '1.0.0');
        $call   = fn (array $args) => $server->handle((string) json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'glossary_build', 'arguments' => (object) $args]]))['result'];

        $dry = $call([]);
        $this->assertFalse($dry['isError']);
        $this->assertTrue($dry['structuredContent']['dryRun']);
        $this->assertSame(0, $this->entryCount());

        $real = $call(['dryRun' => false]);
        $this->assertFalse($real['structuredContent']['dryRun']);
        $this->assertSame(2, $this->entryCount());
    }

    public function testRestBuildRouteStillWrites(): void
    {
        $security = $this->createMock(CorePermissions::class);
        $security->method('isGranted')->willReturn(true);
        $controller = new GlossaryApiController($security, new GlossaryReader($this->db, $this->state, self::PREFIX), $this->builder);

        $body = json_decode((string) $controller->buildAction()->getContent(), true);

        $this->assertSame(2, $body['entryCount']);
        $this->assertSame(2, $this->entryCount(), 'REST POST /api/mcp/glossary/build writes without dryRun');
        $this->assertFalse($this->state->get()['stale']);
    }
}
