<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Service\Access;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Mautic\CoreBundle\Model\AuditLogModel;
use Mautic\CoreBundle\Security\Permissions\AbstractPermissions;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\UserBundle\Entity\Role;
use Mautic\UserBundle\Entity\User;
use Mautic\UserBundle\Model\RoleModel;
use MauticPlugin\MauticMcpBundle\Exception\AccessDefinitionException;
use MauticPlugin\MauticMcpBundle\Service\Access\AccessGuard;
use MauticPlugin\MauticMcpBundle\Service\Access\AccessRoleDefinition;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[Group('area:users-roles')]
#[Group('risk:CRITICO')]
class AccessRoleDefinitionTest extends TestCase
{
    /** @var Role[] */
    private array $roles = [];
    /** @var User[] */
    private array $users = [];
    private MockObject&Connection $connection;
    private MockObject&RoleModel $roleModel;
    private MockObject&AuditLogModel $audit;
    private AccessRoleDefinition $service;

    protected function setUp(): void
    {
        $this->connection = $this->createMock(Connection::class);
        $this->roleModel  = $this->createMock(RoleModel::class);
        $this->audit      = $this->createMock(AuditLogModel::class);

        $repoRole = $this->createMock(EntityRepository::class);
        $repoRole->method('findBy')->willReturnCallback(function (array $criteria): array {
            if (isset($criteria['name'])) {
                return array_values(array_filter($this->roles, static fn (Role $r): bool => $r->getName() === $criteria['name']));
            }

            return $this->roles;
        });
        $repoUser = $this->createMock(EntityRepository::class);
        $repoUser->method('findBy')->willReturnCallback(fn (): array => $this->users);
        $repoUser->method('count')->willReturnCallback(fn (array $c): int => count(array_filter($this->users, static fn (User $u): bool => $u->getRole() === $c['role'])));

        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnCallback(static fn (string $class) => Role::class === $class ? $repoRole : $repoUser);
        $em->method('getConnection')->willReturn($this->connection);

        $leads = $this->createMock(AbstractPermissions::class);
        $leads->method('isEnabled')->willReturn(true);
        $leads->method('getPermissions')->willReturn(['leads' => ['viewown' => 1, 'full' => 1024]]);
        $off = $this->createMock(AbstractPermissions::class);
        $off->method('isEnabled')->willReturn(false);
        $off->method('getPermissions')->willReturn(['hidden' => ['view' => 1]]);
        $security = $this->createMock(CorePermissions::class);
        $security->method('getPermissionObjects')->willReturn(['lead' => $leads, 'off' => $off]);

        $this->service = new AccessRoleDefinition($em, $this->roleModel, $security, $this->audit, new AccessGuard());
    }

    private function role(int $id, string $name, bool $admin = false, array $permissions = []): Role
    {
        $role = new Role();
        $role->setName($name);
        $role->setIsAdmin($admin);
        $role->setRawPermissions($permissions);
        (new \ReflectionProperty(Role::class, 'id'))->setValue($role, $id);

        return $this->roles[] = $role;
    }

    private function user(Role $role, bool $published = true): User
    {
        $user = $this->createMock(User::class);
        $user->method('getRole')->willReturn($role);
        $user->method('isAdmin')->willReturn($role->isAdmin());

        return $this->users[] = $user;
    }

    public function testCatalogListsEnabledPermissionsOnlyAndSorted(): void
    {
        $this->assertSame(['lead:leads' => ['full', 'viewown']], $this->service->catalog());
    }

    public function testExportIsPortableAndAdminRoleHasNoMatrix(): void
    {
        $this->role(1, 'AccessRoleDefinitionTest · export', false, ['lead:leads' => ['viewown', 'full', 'full']]);
        $this->role(2, 'AccessRoleDefinitionTest · export admin', true, ['lead:leads' => ['full']]);

        $normal = $this->service->export('AccessRoleDefinitionTest · export');
        $admin  = $this->service->export('AccessRoleDefinitionTest · export admin');

        $this->assertSame(AccessRoleDefinition::FORMAT, $normal['format']);
        $this->assertArrayNotHasKey('id', $normal);
        $this->assertEquals((object) ['lead:leads' => ['full', 'viewown']], $normal['permissions']);
        $this->assertEquals((object) [], $admin['permissions']);
    }

    public function testExportOfMissingRoleIs404AndOfDuplicatedNameIs409(): void
    {
        $this->role(1, 'AccessRoleDefinitionTest · dup');
        $this->role(2, 'AccessRoleDefinitionTest · dup');

        try {
            $this->service->export('AccessRoleDefinitionTest · none');
            $this->fail('expected 404');
        } catch (AccessDefinitionException $e) {
            $this->assertSame(404, $e->getStatus());
        }
        try {
            $this->service->export('AccessRoleDefinitionTest · dup');
            $this->fail('expected 409');
        } catch (AccessDefinitionException $e) {
            $this->assertSame(409, $e->getStatus());
        }
        try {
            $this->service->exportAll();
            $this->fail('expected 409');
        } catch (AccessDefinitionException $e) {
            $this->assertSame(409, $e->getStatus());
        }
    }

    public function testExportAllListsEveryRoleWithSource(): void
    {
        $this->role(1, 'B');
        $this->role(2, 'A');

        $all = $this->service->exportAll('https://origin.test');

        $this->assertSame(AccessRoleDefinition::FORMAT_LIST, $all['format']);
        $this->assertSame('https://origin.test', $all['source']);
        $this->assertCount(2, $all['roles']);
    }

    public function testDryRunReportsTheChangeAndSavesNothing(): void
    {
        $caller = $this->user($this->role(1, 'AccessRoleDefinitionTest · admin', true));
        $this->role(2, 'AccessRoleDefinitionTest · dry', false, ['lead:leads' => ['viewown']]);
        $this->roleModel->expects($this->never())->method('saveEntity');
        $this->audit->expects($this->never())->method('writeToLog');
        $this->connection->expects($this->never())->method('beginTransaction');

        $report = $this->service->apply([['name' => 'AccessRoleDefinitionTest · dry', 'permissions' => ['lead:leads' => ['full']]]], 'replace', true, false, $caller);

        $this->assertFalse($report['applied']);
        $this->assertTrue($report['dryRun']);
        $role = $report['roles'][0];
        $this->assertTrue($role['changed']);
        $this->assertFalse($role['created']);
        $this->assertEquals((object) ['lead:leads' => ['full']], $role['added']);
        $this->assertEquals((object) ['lead:leads' => ['viewown']], $role['removed']);
    }

    public function testReplaceWritesRoleAndAuditsOnce(): void
    {
        $caller = $this->user($this->role(1, 'AccessRoleDefinitionTest · admin', true));
        $this->role(2, 'AccessRoleDefinitionTest · replace', false, ['lead:leads' => ['viewown']]);
        $this->connection->expects($this->once())->method('beginTransaction');
        $this->connection->expects($this->once())->method('commit');
        $this->roleModel->expects($this->once())->method('setRolePermissions')
            ->with($this->isInstanceOf(Role::class), ['lead:leads' => ['full']]);
        $this->roleModel->expects($this->once())->method('saveEntity');
        $this->audit->expects($this->once())->method('writeToLog')->with($this->callback(
            static fn (array $log): bool => 'apply' === $log['action'] && 'access' === $log['object'] && 'https://origin.test' === $log['details']['source']
                && isset($log['details']['roles']['AccessRoleDefinitionTest · replace'])
        ));

        $report = $this->service->apply([['name' => 'AccessRoleDefinitionTest · replace', 'permissions' => ['lead:leads' => ['full']]]], 'replace', false, false, $caller, 'https://origin.test');

        $this->assertTrue($report['applied']);
    }

    public function testMergeKeepsWhatTheRoleAlreadyHas(): void
    {
        $caller = $this->user($this->role(1, 'AccessRoleDefinitionTest · admin', true));
        $this->role(2, 'AccessRoleDefinitionTest · merge', false, ['lead:leads' => ['viewown']]);
        $this->roleModel->expects($this->once())->method('setRolePermissions')
            ->with($this->anything(), ['lead:leads' => ['full', 'viewown']]);

        $report = $this->service->apply([['name' => 'AccessRoleDefinitionTest · merge', 'permissions' => ['lead:leads' => ['full']]]], 'merge', false, false, $caller);

        $this->assertSame([], (array) $report['roles'][0]['removed']);
    }

    public function testCreatesMissingRole(): void
    {
        $caller = $this->user($this->role(1, 'AccessRoleDefinitionTest · admin', true));
        $this->roleModel->expects($this->once())->method('saveEntity')->with($this->callback(
            static fn (Role $r): bool => 'AccessRoleDefinitionTest · new' === $r->getName()
        ));

        $report = $this->service->apply([['name' => 'AccessRoleDefinitionTest · new', 'description' => 'd', 'permissions' => ['lead:leads' => ['viewown']]]], 'replace', false, false, $caller);

        $this->assertTrue($report['roles'][0]['created']);
        $this->assertTrue($report['applied']);
    }

    public function testUnknownPermissionIsListedAndNotStored(): void
    {
        $caller = $this->user($this->role(1, 'AccessRoleDefinitionTest · admin', true));
        $this->roleModel->expects($this->once())->method('setRolePermissions')
            ->with($this->anything(), ['lead:leads' => ['viewown']]);

        $report = $this->service->apply([['name' => 'AccessRoleDefinitionTest · unknown', 'permissions' => ['lead:leads' => ['viewown', 'bogus'], 'ghost:x' => ['view']]]], 'replace', false, false, $caller);

        $this->assertSame(['ghost:x:view', 'lead:leads:bogus'], $report['roles'][0]['unknownPermissions']);
    }

    public function testStrictRefusesWholeApplyOnUnknownPermission(): void
    {
        $caller = $this->user($this->role(1, 'AccessRoleDefinitionTest · admin', true));
        $this->roleModel->expects($this->never())->method('saveEntity');

        $report = $this->service->apply([['name' => 'AccessRoleDefinitionTest · strict', 'permissions' => ['ghost:x' => ['view']]]], 'replace', false, true, $caller);

        $this->assertFalse($report['applied']);
    }

    public function testNonAdminCallerGets403EvenInDryRun(): void
    {
        $caller = $this->user($this->role(1, 'AccessRoleDefinitionTest · editor', false));
        $this->roleModel->expects($this->never())->method('saveEntity');

        try {
            $this->service->apply([['name' => 'x']], 'replace', true, false, $caller);
            $this->fail('expected 403');
        } catch (AccessDefinitionException $e) {
            $this->assertSame(403, $e->getStatus());
        }
    }

    public function testRemovingIsAdminFromCallersOwnRoleIsBlockedAndNothingSaved(): void
    {
        $adminRole = $this->role(1, 'AccessRoleDefinitionTest · own', true);
        $caller    = $this->user($adminRole);
        $this->user($this->role(3, 'AccessRoleDefinitionTest · other admin', true));
        $this->roleModel->expects($this->never())->method('saveEntity');
        $this->connection->expects($this->never())->method('beginTransaction');

        $report = $this->service->apply([['name' => 'AccessRoleDefinitionTest · own', 'isAdmin' => false]], 'replace', false, false, $caller);

        $this->assertFalse($report['applied']);
        $this->assertContains('Cannot remove isAdmin from your own role.', $report['blockedBy']);
    }

    public function testDemotingTheLastAdminRoleIsBlocked(): void
    {
        $caller = $this->user($this->role(1, 'AccessRoleDefinitionTest · admin', true));
        $this->role(2, 'AccessRoleDefinitionTest · other', false);
        $this->roleModel->expects($this->never())->method('saveEntity');

        $report = $this->service->apply([['name' => 'AccessRoleDefinitionTest · admin', 'isAdmin' => false]], 'replace', false, false, $caller);

        $this->assertContains('Would leave no active admin user.', $report['blockedBy']);
        $this->assertFalse($report['applied']);
    }

    public function testMergeNeverTakesIsAdminAway(): void
    {
        $caller = $this->user($this->role(1, 'AccessRoleDefinitionTest · admin', true));

        $report = $this->service->apply([['name' => 'AccessRoleDefinitionTest · admin', 'isAdmin' => false]], 'merge', true, false, $caller);

        $this->assertSame([], $report['blockedBy']);
        $this->assertFalse($report['roles'][0]['isAdminChange']);
    }

    public function testUsersAffectedIsCountedForAChangedRole(): void
    {
        $caller = $this->user($this->role(1, 'AccessRoleDefinitionTest · admin', true));
        $role   = $this->role(2, 'AccessRoleDefinitionTest · users', false, ['lead:leads' => ['viewown']]);
        $this->user($role);
        $this->user($role);

        $report = $this->service->apply([['name' => 'AccessRoleDefinitionTest · users', 'permissions' => ['lead:leads' => ['full']]]], 'replace', true, false, $caller);

        $this->assertSame(2, $report['roles'][0]['usersAffected']);
    }

    public function testUnchangedRoleSavesNothing(): void
    {
        $caller = $this->user($this->role(1, 'AccessRoleDefinitionTest · admin', true));
        $this->role(2, 'AccessRoleDefinitionTest · same', false, ['lead:leads' => ['viewown']]);
        $this->roleModel->expects($this->never())->method('saveEntity');

        $report = $this->service->apply([['name' => 'AccessRoleDefinitionTest · same', 'permissions' => ['lead:leads' => ['viewown']]]], 'replace', false, false, $caller);

        $this->assertFalse($report['roles'][0]['changed']);
    }

    /**
     * @dataProvider badRequests
     */
    public function testBadDefinitionsAreRejectedWith400(array $definitions, string $mode): void
    {
        $caller = $this->user($this->role(1, 'AccessRoleDefinitionTest · admin', true));
        $this->roleModel->expects($this->never())->method('saveEntity');

        try {
            $this->service->apply($definitions, $mode, false, false, $caller);
            $this->fail('expected 400');
        } catch (AccessDefinitionException $e) {
            $this->assertSame(400, $e->getStatus());
        }
    }

    public static function badRequests(): array
    {
        return [
            'bad mode'       => [[['name' => 'a']], 'wipe'],
            'no name'        => [[['permissions' => []]], 'replace'],
            'wrong format'   => [[['name' => 'a', 'format' => 'other.v9']], 'replace'],
            'isAdmin string' => [[['name' => 'a', 'isAdmin' => 'yes']], 'replace'],
            'twice'          => [[['name' => 'a'], ['name' => 'A']], 'replace'],
        ];
    }

    public function testFailureWhileSavingRollsBackTheTransaction(): void
    {
        $caller = $this->user($this->role(1, 'AccessRoleDefinitionTest · admin', true));
        $this->roleModel->method('saveEntity')->willThrowException(new \RuntimeException('db down'));
        $this->connection->expects($this->once())->method('rollBack');
        $this->connection->expects($this->never())->method('commit');
        $this->audit->expects($this->never())->method('writeToLog');

        $this->expectException(\RuntimeException::class);
        $this->service->apply([['name' => 'AccessRoleDefinitionTest · boom']], 'replace', false, false, $caller);
    }
}
