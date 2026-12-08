<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Service\Confirmation;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Mautic\CoreBundle\Helper\EncryptionHelper;
use MauticPlugin\MauticMcpBundle\Exception\ConfirmationException;
use MauticPlugin\MauticMcpBundle\Service\Confirmation\ConfirmationService;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Real MySQL with a throwaway table under the prefix `tconfsvc_`: a confirmation key is valid for its user from any OAuth client, never for another user.
 */
#[Group('area:mcp')]
#[Group('risk:DADOS')]
class ConfirmationServiceLoadDbTest extends TestCase
{
    private const PREFIX = 'tconfsvc_';
    private const KEY    = '66666666-6666-4666-8666-666666666666';

    private Connection $db;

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
        $this->db->executeStatement('DROP TABLE IF EXISTS '.self::PREFIX.'mcp_confirmations');
        $this->db->executeStatement('CREATE TABLE '.self::PREFIX.'mcp_confirmations (id CHAR(36) NOT NULL PRIMARY KEY, tool VARCHAR(190) NOT NULL, args MEDIUMTEXT NOT NULL, fingerprint CHAR(64) NOT NULL, user_id INT NOT NULL, client_id VARCHAR(190) DEFAULT NULL, channel VARCHAR(8) NOT NULL, created_at DATETIME NOT NULL, expires_at DATETIME NOT NULL)');
        $this->db->insert(self::PREFIX.'mcp_confirmations', [
            'id' => self::KEY, 'tool' => 'segment_edit', 'args' => '{"segmentId":5}', 'fingerprint' => str_repeat('a', 64), 'user_id' => 1,
            'client_id' => '7', 'channel' => 'mcp', 'created_at' => gmdate('Y-m-d H:i:s'), 'expires_at' => gmdate('Y-m-d H:i:s', strtotime('+3 days')),
        ]);
    }

    protected function tearDown(): void
    {
        $this->db->executeStatement('DROP TABLE IF EXISTS '.self::PREFIX.'mcp_confirmations');
    }

    private function serviceFor(int $userId, ?string $clientId): ConfirmationService
    {
        $encryption = $this->createMock(EncryptionHelper::class);
        $encryption->method('decrypt')->willReturnCallback(static fn (string $v) => json_decode($v, true));
        $service = $this->getMockBuilder(ConfirmationService::class)
            ->setConstructorArgs([$this->db, $encryption, $this->createMock(TokenStorageInterface::class), $this->createMock(\FOS\OAuthServerBundle\Model\AccessTokenManagerInterface::class), self::PREFIX])
            ->onlyMethods(['userId', 'clientId'])
            ->getMock();
        $service->method('userId')->willReturn($userId);
        $service->method('clientId')->willReturn($clientId);

        return $service;
    }

    public function testKeyIssuedByAnotherClientOfTheSameUserLoads(): void
    {
        $row = $this->serviceFor(1, '99')->load(self::KEY);

        $this->assertSame(self::KEY, $row['id']);
        $this->assertSame(['segmentId' => 5], $row['args']);
        $this->assertSame('segment_edit', $row['tool']);
    }

    public function testKeyLoadsWithoutAnyClientForTheSameUser(): void
    {
        $this->assertSame(self::KEY, $this->serviceFor(1, null)->load(self::KEY)['id']);
    }

    public function testKeyOfAnotherUserIsRejectedEvenFromTheSameClient(): void
    {
        $this->expectException(ConfirmationException::class);

        $this->serviceFor(2, '7')->load(self::KEY);
    }
}
