<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Service\Confirmation;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Mautic\CoreBundle\Helper\EncryptionHelper;
use MauticPlugin\MauticMcpBundle\Service\Confirmation\ConfirmationLister;
use MauticPlugin\MauticMcpBundle\Service\Confirmation\ConfirmationService;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Real MySQL (the stack's DB) with throwaway tables under the prefix `tconfirm_`: who sees which key, expiry, lookup and discard are SQL behavior.
 */
#[Group('area:mcp')]
#[Group('risk:DADOS')]
class ConfirmationListerDbTest extends TestCase
{
    private const PREFIX = 'tconfirm_';
    private const MINE   = '11111111-1111-4111-8111-111111111111';
    private const OTHER  = '22222222-2222-4222-8222-222222222222';
    private const OLD    = '33333333-3333-4333-8333-333333333333';

    private Connection $db;
    private ConfirmationLister $lister;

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
        $this->db->executeStatement("CREATE TABLE {$p}mcp_confirmations (id CHAR(36) NOT NULL PRIMARY KEY, tool VARCHAR(190) NOT NULL, args MEDIUMTEXT NOT NULL, fingerprint CHAR(64) NOT NULL, user_id INT NOT NULL, client_id VARCHAR(190) DEFAULT NULL, channel VARCHAR(8) NOT NULL, created_at DATETIME NOT NULL, expires_at DATETIME NOT NULL)");
        $this->db->executeStatement("CREATE TABLE {$p}users (id INT PRIMARY KEY, username VARCHAR(190), first_name VARCHAR(190), last_name VARCHAR(190))");
        $this->db->executeStatement("CREATE TABLE {$p}oauth2_clients (id INT PRIMARY KEY, name VARCHAR(190))");
        $this->db->insert($p.'users', ['id' => 1, 'username' => 'ana', 'first_name' => 'Ana', 'last_name' => 'Silva']);
        $this->db->insert($p.'users', ['id' => 2, 'username' => 'bob', 'first_name' => '', 'last_name' => '']);
        $this->db->insert($p.'oauth2_clients', ['id' => 7, 'name' => 'Claude']);
        $this->key(self::MINE, 1, ['segmentId' => 5, 'password' => 'hunter2', 'ids' => [1, 2, 3], 'on' => true], '+3 days', '7');
        $this->key(self::OTHER, 2, ['x' => 1], '+3 days', null);
        $this->key(self::OLD, 1, ['x' => 2], '-1 day', '7');

        $encryption = $this->createMock(EncryptionHelper::class);
        $encryption->method('decrypt')->willReturnCallback(static fn (string $v) => json_decode($v, true));
        $confirmations = $this->createMock(ConfirmationService::class);
        $confirmations->method('userId')->willReturn(1);
        $confirmations->method('clientId')->willReturn('7');
        $this->lister = new ConfirmationLister($this->db, $encryption, $confirmations, $p);
    }

    protected function tearDown(): void
    {
        $this->dropTables();
    }

    private function dropTables(): void
    {
        foreach (['mcp_confirmations', 'users', 'oauth2_clients'] as $t) {
            $this->db->executeStatement('DROP TABLE IF EXISTS '.self::PREFIX.$t);
        }
    }

    /** @param array<string, mixed> $args */
    private function key(string $id, int $user, array $args, string $expires, ?string $client): void
    {
        $this->db->insert(self::PREFIX.'mcp_confirmations', [
            'id' => $id, 'tool' => 'segment_edit', 'args' => json_encode($args), 'fingerprint' => str_repeat('a', 64), 'user_id' => $user,
            'client_id' => $client, 'channel' => 'mcp', 'created_at' => gmdate('Y-m-d H:i:s'), 'expires_at' => gmdate('Y-m-d H:i:s', strtotime($expires)),
        ]);
    }

    /** @return list<string> */
    private function keys(array $result): array
    {
        return array_column($result['items'], 'key');
    }

    public function testNonAdminScopeShowsOnlyOwnKeys(): void
    {
        $result = $this->lister->list(1);

        $this->assertEqualsCanonicalizing([self::MINE, self::OLD], $this->keys($result));
        $this->assertSame(2, $result['total']);
    }

    public function testAdminScopeShowsEveryonesKeys(): void
    {
        $this->assertCount(3, $this->lister->list(null)['items']);
    }

    public function testStatusAndSecretMaskedSummary(): void
    {
        $items = array_column($this->lister->list(null)['items'], null, 'key');

        $this->assertSame('pending', $items[self::MINE]['status']);
        $this->assertSame('expired', $items[self::OLD]['status']);
        $this->assertSame('segmentId=5, password=***, ids=[3], on=true', $items[self::MINE]['summary']);
        $this->assertStringNotContainsString('hunter2', json_encode($items));
        $this->assertSame('Ana Silva', $items[self::MINE]['user']);
        $this->assertSame('bob', $items[self::OTHER]['user']);
        $this->assertSame('Claude', $items[self::MINE]['client']);
    }

    public function testAnswerableHereOnlyForPendingSameUserAndClient(): void
    {
        $items = array_column($this->lister->list(null, '', 1, 30, true)['items'], null, 'key');

        $this->assertTrue($items[self::MINE]['answerableHere']);
        $this->assertFalse($items[self::OTHER]['answerableHere'], 'another user');
        $this->assertFalse($items[self::OLD]['answerableHere'], 'expired');
    }

    public function testKeyFromAnotherClientOfTheSameUserIsAnswerableHere(): void
    {
        $this->key('55555555-5555-4555-8555-555555555555', 1, ['x' => 3], '+3 days', '99');

        $items = array_column($this->lister->list(null, '', 1, 30, true)['items'], null, 'key');

        $this->assertTrue($items['55555555-5555-4555-8555-555555555555']['answerableHere'], 'client 99 differs from the current client 7');
    }

    public function testSearchByPartOfKeyAndPaging(): void
    {
        $this->assertSame([self::OTHER], $this->keys($this->lister->list(null, '2222')));
        $this->assertSame([], $this->lister->list(null, '%')['items'], 'LIKE wildcards are escaped');

        $page = $this->lister->list(null, '', 2, 2);
        $this->assertCount(1, $page['items']);
        $this->assertSame(3, $page['total']);
    }

    public function testLookupHidesOtherUsersKeyFromNonAdmin(): void
    {
        $this->assertSame('missing', $this->lister->lookup(self::OTHER, 1, false)['state']);
        $this->assertSame('missing', $this->lister->lookup('44444444-4444-4444-8444-444444444444', 1, true)['state']);
        $this->assertSame('found', $this->lister->lookup(strtoupper(self::MINE), 1, false)['state']);
        $this->assertSame('found', $this->lister->lookup(self::OTHER, 1, true)['state']);
        $this->assertSame('expired', $this->lister->lookup(self::OLD, 1, false)['item']['status']);
    }

    public function testListWithLookupAddsLookupOnlyForFullKey(): void
    {
        $this->assertArrayNotHasKey('lookup', $this->lister->listWithLookup(1, '1111', 1, 30, 1, false));
        $full = $this->lister->listWithLookup(1, self::MINE, 1, 30, 1, false);
        $this->assertSame('found', $full['lookup']['state']);
        $this->assertTrue($full['lookup']['item']['answerableHere']);
    }

    public function testDiscardOwnOrAdminOnly(): void
    {
        $this->assertFalse($this->lister->discard(self::OTHER, 1, false), 'non-admin cannot discard another user key');
        $this->assertSame('found', $this->lister->lookup(self::OTHER, 1, true)['state']);
        $this->assertTrue($this->lister->discard(self::MINE, 1, false));
        $this->assertSame('missing', $this->lister->lookup(self::MINE, 1, true)['state']);
        $this->assertTrue($this->lister->discard(self::OTHER, 1, true));
        $this->assertFalse($this->lister->discard(self::OTHER, 1, true), 'already gone');
    }
}
