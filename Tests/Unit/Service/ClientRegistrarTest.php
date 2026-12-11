<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Service;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\AbstractSchemaManager;
use Doctrine\ORM\EntityManagerInterface;
use Mautic\ApiBundle\Entity\oAuth2\Client;
use Mautic\CoreBundle\Helper\CacheStorageHelper;
use Mautic\CoreBundle\Helper\CoreParametersHelper;
use MauticPlugin\MauticMcpBundle\Exception\RegistrationException;
use MauticPlugin\MauticMcpBundle\Service\ClientRegistrar;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('area:mcp')]
#[Group('risk:FLUXO')]
class ClientRegistrarTest extends TestCase
{
    /** @var list<object> */
    private array $persisted = [];
    /** @var list<array{string, array<string, mixed>}> */
    private array $inserted = [];

    private function registrar(): ClientRegistrar
    {
        $conn = $this->createMock(Connection::class);
        $conn->method('insert')->willReturnCallback(function (string $t, array $d) { $this->inserted[] = [$t, $d]; return 1; });
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getConnection')->willReturn($conn);
        $em->method('persist')->willReturnCallback(function ($o) { $this->persisted[] = $o; });

        return new ClientRegistrar($em, $this->createMock(CacheStorageHelper::class));
    }

    private function valid(array $extra = []): array
    {
        return $extra + ['redirect_uris' => ['https://claude.ai/cb'], 'client_name' => 'client-registrar · valid'];
    }

    public function testRegisteredClientIsAuthCodeOnlyWithoutRoleAndMarkedForPkce(): void
    {
        $out = $this->registrar()->register($this->valid());

        self::assertCount(1, $this->persisted);
        /** @var Client $client */
        $client = $this->persisted[0];
        self::assertSame(['authorization_code', 'refresh_token'], array_values($client->getAllowedGrantTypes()));
        self::assertNotContains('client_credentials', $client->getAllowedGrantTypes());
        $role = new \ReflectionProperty(Client::class, 'role');
        self::assertNull($role->getValue($client), 'no role of its own: it comes from the user who logs in');
        self::assertCount(1, $this->inserted, 'PKCE marker row is written with the client');
        self::assertSame(['authorization_code', 'refresh_token'], $out['grant_types']);
        self::assertSame(['code'], $out['response_types']);
        self::assertSame($client->getPublicId(), $out['client_id']);
        self::assertSame('MCP · client-registrar · valid', $client->getName());
    }

    /** @dataProvider badMetadata */
    #[\PHPUnit\Framework\Attributes\DataProvider('badMetadata')]
    public function testInvalidMetadataIsRejectedAndNothingIsCreated(array $meta, string $code): void
    {
        try {
            $this->registrar()->register($meta);
            self::fail('expected RegistrationException');
        } catch (RegistrationException $e) {
            self::assertSame($code, $e->getErrorCode());
        }
        self::assertSame([], $this->persisted);
        self::assertSame([], $this->inserted);
    }

    public static function badMetadata(): iterable
    {
        $ok = ['redirect_uris' => ['https://claude.ai/cb']];
        yield 'client_credentials grant' => [$ok + ['grant_types' => ['authorization_code', 'client_credentials']], 'invalid_client_metadata'];
        yield 'implicit response type' => [$ok + ['response_types' => ['token']], 'invalid_client_metadata'];
        yield 'bad auth method' => [$ok + ['token_endpoint_auth_method' => 'none'], 'invalid_client_metadata'];
        yield 'no redirect uris' => [[], 'invalid_redirect_uri'];
        yield 'http remote redirect' => [['redirect_uris' => ['http://evil.test/cb']], 'invalid_redirect_uri'];
        yield 'fragment redirect' => [['redirect_uris' => ['https://claude.ai/cb#x']], 'invalid_redirect_uri'];
        yield 'https host not on allowlist' => [['redirect_uris' => ['https://evil.test/cb']], 'invalid_redirect_uri'];
        yield 'allowed host as subdomain of attacker' => [['redirect_uris' => ['https://claude.ai.evil.test/cb']], 'invalid_redirect_uri'];
        yield 'userinfo trick' => [['redirect_uris' => ['https://claude.ai@evil.test/cb']], 'invalid_redirect_uri'];
        yield 'one bad uri among good' => [['redirect_uris' => ['https://claude.ai/cb', 'https://evil.test/cb']], 'invalid_redirect_uri'];
        yield 'javascript redirect' => [['redirect_uris' => ['javascript:alert(1)']], 'invalid_redirect_uri'];
    }

    public function testLocalhostHttpRedirectIsAllowed(): void
    {
        self::assertTrue(ClientRegistrar::isAllowedRedirectUri('http://127.0.0.1:33418/cb'));
        self::assertTrue(ClientRegistrar::isAllowedRedirectUri('http://localhost/cb'));
        self::assertFalse(ClientRegistrar::isAllowedRedirectUri('http://localhost.evil.test/cb'));
    }

    public function testRateLimitStopsAfterTheLimit(): void
    {
        $store = [];
        $cache = $this->createMock(CacheStorageHelper::class);
        $cache->method('set')->willReturnCallback(function (string $k, $v) use (&$store) { $store[$k] = $v; return true; });
        $cache->method('get')->willReturnCallback(function (string $k) use (&$store) { return $store[$k] ?? false; });
        $reg = new ClientRegistrar($this->createMock(EntityManagerInterface::class), $cache);

        for ($i = 0; $i < ClientRegistrar::RATE_LIMIT; ++$i) {
            self::assertTrue($reg->allow('10.0.0.1'));
        }
        self::assertFalse($reg->allow('10.0.0.1'));
        self::assertTrue($reg->allow('10.0.0.2'));
    }

    /** @return array{ClientRegistrar, \ArrayObject} */
    private function limited(): array
    {
        $store = new \ArrayObject();
        $cache = $this->createMock(CacheStorageHelper::class);
        $cache->method('set')->willReturnCallback(function (string $k, $v) use ($store) { $store[$k] = $v; return true; });
        $cache->method('get')->willReturnCallback(fn (string $k) => $store[$k] ?? false);

        return [new ClientRegistrar($this->createMock(EntityManagerInterface::class), $cache), $store];
    }

    private function bucketKey(string $key): string
    {
        return $key.'_'.intdiv(time(), ClientRegistrar::RATE_WINDOW);
    }

    private function ipKey(string $subject): string
    {
        return 'mcp_dcr_rate_'.hash('sha256', $subject);
    }

    public function testOperatorAllowlistParameterReplacesDefaults(): void
    {
        $params = $this->createMock(CoreParametersHelper::class);
        $params->method('get')->willReturn(' Example.ORG , other.test');
        $conn = $this->createMock(Connection::class);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getConnection')->willReturn($conn);
        $reg = new ClientRegistrar($em, $this->createMock(CacheStorageHelper::class), $params);

        self::assertSame(['example.org', 'other.test'], $reg->allowedRedirectHosts());
        $out = $reg->register(['redirect_uris' => ['https://EXAMPLE.org/cb'], 'client_name' => 'client-registrar · operator hosts']);
        self::assertSame(['https://EXAMPLE.org/cb'], $out['redirect_uris']);
        $this->expectException(RegistrationException::class);
        $reg->register(['redirect_uris' => ['https://claude.ai/cb'], 'client_name' => 'client-registrar · operator hosts']);
    }

    public function testIpv6AddressesOfOneSlash64ShareTheLimit(): void
    {
        [$reg] = $this->limited();
        for ($i = 0; $i < ClientRegistrar::RATE_LIMIT; ++$i) {
            self::assertTrue($reg->allow('2001:db8:1:2::'.dechex($i + 1)));
        }
        self::assertFalse($reg->allow('2001:db8:1:2:ffff::9'), 'rotating the host part does not escape the limit');
        self::assertTrue($reg->allow('2001:db8:1:3::1'), 'another /64 is independent');
        self::assertSame('1.2.3.4', ClientRegistrar::rateSubject('::ffff:1.2.3.4'));
        self::assertSame('1.2.3.4', ClientRegistrar::rateSubject('1.2.3.4'));
    }

    public function testPreviousWindowBucketFullDoesNotBlockCurrentWindow(): void
    {
        [$reg, $store] = $this->limited();
        $prev = intdiv(time(), ClientRegistrar::RATE_WINDOW) - 1;
        $store[$this->ipKey('10.9.9.9').'_'.$prev]         = ClientRegistrar::RATE_LIMIT;
        $store['mcp_dcr_rate_global_'.$prev]                = ClientRegistrar::GLOBAL_RATE_LIMIT;

        self::assertTrue($reg->allow('10.9.9.9'));
        self::assertSame(1, $store[$this->bucketKey($this->ipKey('10.9.9.9'))]);
        self::assertSame(1, $store[$this->bucketKey('mcp_dcr_rate_global')]);
    }

    public function testGlobalCapFullBlocksAndDoesNotChargeTheIp(): void
    {
        [$reg, $store] = $this->limited();
        $store[$this->bucketKey('mcp_dcr_rate_global')] = ClientRegistrar::GLOBAL_RATE_LIMIT;

        self::assertFalse($reg->allow('10.8.8.8'));
        self::assertArrayNotHasKey($this->bucketKey($this->ipKey('10.8.8.8')), $store->getArrayCopy());
        self::assertSame(ClientRegistrar::GLOBAL_RATE_LIMIT, $store[$this->bucketKey('mcp_dcr_rate_global')]);
    }

    public function testIpLimitFullBlocksAndDoesNotChargeTheGlobalCap(): void
    {
        [$reg, $store] = $this->limited();
        $store[$this->bucketKey($this->ipKey('10.7.7.7'))] = ClientRegistrar::RATE_LIMIT;
        $store[$this->bucketKey('mcp_dcr_rate_global')]    = 5;

        self::assertFalse($reg->allow('10.7.7.7'));
        self::assertSame(5, $store[$this->bucketKey('mcp_dcr_rate_global')]);
        self::assertSame(ClientRegistrar::RATE_LIMIT, $store[$this->bucketKey($this->ipKey('10.7.7.7'))]);
    }

    public function testGlobalCapIsSharedAcrossIps(): void
    {
        [$reg, $store] = $this->limited();
        $store[$this->bucketKey('mcp_dcr_rate_global')] = ClientRegistrar::GLOBAL_RATE_LIMIT - 1;

        self::assertTrue($reg->allow('10.6.6.1'));
        self::assertFalse($reg->allow('10.6.6.2'));
    }

    public function testIsRegisteredClientLooksUpTheMarkerAndFailsClosed(): void
    {
        $sm = $this->createMock(AbstractSchemaManager::class);
        $sm->method('tablesExist')->willReturn(true);
        $conn = $this->createMock(Connection::class);
        $conn->method('createSchemaManager')->willReturn($sm);
        $conn->method('fetchOne')->willReturnCallback(fn (string $sql, array $p) => 7 === $p[0] ? 7 : false);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getConnection')->willReturn($conn);
        $reg = new ClientRegistrar($em, $this->createMock(CacheStorageHelper::class));

        self::assertTrue($reg->isRegisteredClient('7_abc'));
        self::assertFalse($reg->isRegisteredClient('8_abc'));
        self::assertFalse($reg->isRegisteredClient('garbage'));

        $broken = $this->createMock(Connection::class);
        $broken->method('createSchemaManager')->willThrowException(new \RuntimeException('db down'));
        $em2 = $this->createMock(EntityManagerInterface::class);
        $em2->method('getConnection')->willReturn($broken);
        self::assertTrue((new ClientRegistrar($em2, $this->createMock(CacheStorageHelper::class)))->isRegisteredClient('7_abc'));
    }

    /**
     * A registrar whose DB already holds $existing (marked as registered), to prove reuse only on client_id + client_secret.
     *
     */
    private function registrarWith(Client $existing): ClientRegistrar
    {
        $conn = $this->createMock(Connection::class);
        $conn->method('fetchFirstColumn')->willReturn([7]);
        $repo = $this->createMock(\Doctrine\ORM\EntityRepository::class);
        $repo->method('findBy')->willReturnCallback(fn (array $c) => 'MCP · client-registrar · valid' === $c['name'] ? [$existing] : []);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getConnection')->willReturn($conn);
        $em->method('getRepository')->willReturn($repo);
        $em->method('persist')->willReturnCallback(function ($o) { $this->persisted[] = $o; });

        return new ClientRegistrar($em, $this->createMock(CacheStorageHelper::class));
    }

    private function existingClient(): Client
    {
        $c = new Client();
        $c->setName('MCP · client-registrar · valid');
        $c->setRedirectUris(['https://claude.ai/cb', 'https://claude.ai/cb2']);

        return $c;
    }

    private function meta(array $extra = []): array
    {
        return $extra + ['redirect_uris' => ['https://claude.ai/cb2', 'https://claude.ai/cb'], 'client_name' => 'client-registrar · valid'];
    }

    public function testSameNameAndRedirectsWithoutProofCreatesNewClient(): void
    {
        $existing = $this->existingClient();
        $reg = $this->registrarWith($existing);

        $out = $reg->register($this->meta());

        self::assertCount(1, $this->persisted, 'no proof: a new client is created');
        self::assertNotSame($existing->getPublicId(), $out['client_id']);
        self::assertNotSame($existing->getSecret(), $out['client_secret'], 'the existing secret is never handed out');
    }

    public function testCorrectClientIdAndSecretReusesTheSameClient(): void
    {
        $existing = $this->existingClient();
        $reg = $this->registrarWith($existing);

        $out = $reg->register($this->meta(['client_id' => $existing->getPublicId(), 'client_secret' => $existing->getSecret()]));

        self::assertSame([], $this->persisted, 'nothing new is created');
        self::assertSame($existing->getPublicId(), $out['client_id']);
        self::assertSame($existing->getSecret(), $out['client_secret']);
    }

    public function testWrongSecretCreatesNewClient(): void
    {
        $existing = $this->existingClient();
        $reg = $this->registrarWith($existing);

        $out = $reg->register($this->meta(['client_id' => $existing->getPublicId(), 'client_secret' => 'wrong-secret']));

        self::assertCount(1, $this->persisted);
        self::assertNotSame($existing->getPublicId(), $out['client_id']);
        self::assertNotSame($existing->getSecret(), $out['client_secret']);
    }

    public function testProofWithDifferentRedirectUrisCreatesNewClient(): void
    {
        $existing = $this->existingClient();
        $reg = $this->registrarWith($existing);

        $out = $reg->register($this->meta(['redirect_uris' => ['https://claude.ai/other'], 'client_id' => $existing->getPublicId(), 'client_secret' => $existing->getSecret()]));

        self::assertCount(1, $this->persisted);
        self::assertNotSame($existing->getPublicId(), $out['client_id']);
    }
}
