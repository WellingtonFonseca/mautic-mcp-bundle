<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Mcp\Tool;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Mautic\CoreBundle\Helper\UserHelper;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\UserBundle\Entity\Role;
use Mautic\UserBundle\Entity\User;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Access\AccessRoleGetTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Access\AccessRolesListTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Access\AccessRolesLookupTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Access\AccessUserCheckPermissionTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Access\AccessUserGetTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Access\AccessUserSelfTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Access\AccessUsersListTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\AccessPatches\AccessPermissionsCatalogTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\AccessPatches\AccessRoleGetDefinitionTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\AccessPatches\AccessRolesExportTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\AccessPatches\AccessUsersExportTool;
use MauticPlugin\MauticPatchesBundle\Exception\AccessDefinitionException;
use MauticPlugin\MauticPatchesBundle\Service\Access\AccessRoleDefinition;
use MauticPlugin\MauticPatchesBundle\Service\Access\AccessUserDefinition;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('area:mcp')]
#[Group('risk:CRITICO')]
class AccessToolsTest extends TestCase
{
    private function perms(bool $granted): CorePermissions
    {
        $p = $this->createMock(CorePermissions::class);
        $p->method('isGranted')->willReturn($granted);

        return $p;
    }

    private function role(int $id, string $name, bool $admin = false): Role
    {
        $r = $this->getMockBuilder(Role::class)->onlyMethods(['getId'])->getMock();
        $r->method('getId')->willReturn($id);
        $r->setName($name);
        $r->setIsAdmin($admin);
        $r->setDescription('d '.$name);

        return $r;
    }

    private function user(int $id, string $username, ?Role $role = null): User
    {
        $u = $this->getMockBuilder(User::class)->onlyMethods(['getId'])->getMock();
        $u->method('getId')->willReturn($id);
        $u->setUsername($username);
        $u->setEmail($username.'@example.test');
        $u->setPassword('$2y$13$SECRET-HASH-MUST-NOT-LEAK');
        if ($role) {
            $u->setRole($role);
        }

        return $u;
    }

    private function em(?EntityRepository $repo = null): EntityManagerInterface
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repo ?? $this->createMock(EntityRepository::class));

        return $em;
    }

    private function userHelper(?User $u): UserHelper
    {
        $h = $this->createMock(UserHelper::class);
        $h->method('getUser')->willReturn($u);

        return $h;
    }

    public function testEveryAccessToolIsAnnotatedReadOnly(): void
    {
        $p = $this->perms(true);
        $em = $this->em();
        $tools = [
            new AccessRoleGetTool($em, $p), new AccessRolesListTool($em, $p), new AccessRolesLookupTool($em, $p),
            new AccessUserCheckPermissionTool($em, $p, $this->userHelper(null)), new AccessUserGetTool($em, $p),
            new AccessUserSelfTool($this->userHelper(null)), new AccessUsersListTool($em, $p),
            new AccessPermissionsCatalogTool($this->createMock(AccessRoleDefinition::class), $p),
            new AccessRoleGetDefinitionTool($this->createMock(AccessRoleDefinition::class), $p),
            new AccessRolesExportTool($this->createMock(AccessRoleDefinition::class), $p),
            new AccessUsersExportTool($this->createMock(AccessUserDefinition::class), $this->userHelper(null)),
        ];
        $names = [];
        foreach ($tools as $t) {
            $a = $t->annotations();
            $this->assertTrue($a['readOnlyHint'], $t->name());
            $this->assertFalse($a['destructiveHint'], $t->name());
            $this->assertFalse($t->inputSchema()['additionalProperties'], $t->name());
            $names[] = $t->name();
        }
        $this->assertCount(11, array_unique($names));
    }

    public function testReadToolsRefuseWithoutPermission(): void
    {
        $p = $this->perms(false);
        $em = $this->em();
        $roles = $this->createMock(AccessRoleDefinition::class);
        $roles->expects($this->never())->method($this->anything());
        $cases = [
            [new AccessRoleGetTool($em, $p), ['id' => 1]],
            [new AccessRolesListTool($em, $p), []],
            [new AccessRolesLookupTool($em, $p), []],
            [new AccessUserGetTool($em, $p), ['id' => 1]],
            [new AccessUsersListTool($em, $p), []],
            [new AccessPermissionsCatalogTool($roles, $p), []],
            [new AccessRoleGetDefinitionTool($roles, $p), ['name' => 'x']],
            [new AccessRolesExportTool($roles, $p), []],
        ];
        foreach ($cases as [$tool, $args]) {
            $r = $tool->call($args);
            $this->assertTrue($r['isError'], $tool->name());
            $this->assertStringContainsString('You need', $r['content'][0]['text'], $tool->name());
        }
    }

    public function testUnknownArgumentIsRejected(): void
    {
        $r = (new AccessRolesListTool($this->em(), $this->perms(true)))->call(['bogus' => 1]);
        $this->assertTrue($r['isError']);
        $this->assertSame('Unknown argument: bogus.', $r['content'][0]['text']);
    }

    public function testRolesListReturnsRoles(): void
    {
        $query = $this->getMockBuilder(\Doctrine\ORM\AbstractQuery::class)->disableOriginalConstructor()->onlyMethods(['getResult'])->addMethods([])->getMockForAbstractClass();
        $query->method('getResult')->willReturn([$this->role(1, 'Admin', true), $this->role(2, 'Editor')]);
        $qb = $this->createMock(\Doctrine\ORM\QueryBuilder::class);
        $qb->method('orderBy')->willReturnSelf();
        $qb->method('andWhere')->willReturnSelf();
        $qb->method('setParameter')->willReturnSelf();
        $qb->method('getQuery')->willReturn($query);
        $repo = $this->createMock(EntityRepository::class);
        $repo->method('createQueryBuilder')->willReturn($qb);

        $r = (new AccessRolesListTool($this->em($repo), $this->perms(true)))->call([]);

        $this->assertFalse($r['isError']);
        $this->assertSame(2, $r['structuredContent']['count']);
        $this->assertSame(['id' => 2, 'name' => 'Editor', 'description' => 'd Editor', 'isAdmin' => false], $r['structuredContent']['roles'][1]);
        $this->assertTrue($r['structuredContent']['roles'][0]['isAdmin']);
    }

    public function testRoleGetNeedsIdOrNameAndReportsNotFound(): void
    {
        $repo = $this->createMock(EntityRepository::class);
        $repo->method('find')->willReturn(null);
        $repo->method('findBy')->willReturn([]);
        $tool = new AccessRoleGetTool($this->em($repo), $this->perms(true));

        $this->assertSame('Provide "id" or "name".', $tool->call([])['content'][0]['text']);
        $this->assertSame('Role not found.', $tool->call(['id' => 99])['content'][0]['text']);
        $this->assertSame('Role not found.', $tool->call(['id' => 'abc'])['content'][0]['text']);
        $this->assertSame('Role not found.', $tool->call(['name' => 'nope'])['content'][0]['text']);
    }

    public function testRoleGetRefusesAmbiguousName(): void
    {
        $repo = $this->createMock(EntityRepository::class);
        $repo->method('findBy')->willReturn([$this->role(1, 'Dup'), $this->role(2, 'Dup')]);
        $r = (new AccessRoleGetTool($this->em($repo), $this->perms(true)))->call(['name' => 'Dup']);

        $this->assertTrue($r['isError']);
        $this->assertStringContainsString('Two roles are named "Dup"', $r['content'][0]['text']);
    }

    public function testUserGetNeverLeaksPasswordAndShowsRole(): void
    {
        $repo = $this->createMock(EntityRepository::class);
        $repo->method('find')->willReturn($this->user(7, 'ana', $this->role(2, 'Editor')));
        $r = (new AccessUserGetTool($this->em($repo), $this->perms(true)))->call(['id' => 7]);

        $this->assertFalse($r['isError']);
        $this->assertSame('ana', $r['structuredContent']['username']);
        $this->assertSame(['id' => 2, 'name' => 'Editor', 'isAdmin' => false], $r['structuredContent']['role']);
        $this->assertStringNotContainsString('SECRET-HASH', $r['content'][0]['text']);
        $this->assertArrayNotHasKey('password', $r['structuredContent']);
    }

    public function testUserGetNeedsIdOrUsernameAndReportsNotFound(): void
    {
        $repo = $this->createMock(EntityRepository::class);
        $repo->method('findOneBy')->willReturn(null);
        $tool = new AccessUserGetTool($this->em($repo), $this->perms(true));

        $this->assertSame('Provide "id" or "username".', $tool->call([])['content'][0]['text']);
        $this->assertSame('User not found.', $tool->call(['username' => 'ghost'])['content'][0]['text']);
    }

    public function testUserSelfReturnsCallerOrError(): void
    {
        $ok = (new AccessUserSelfTool($this->userHelper($this->user(3, 'me'))))->call([]);
        $this->assertSame('me', $ok['structuredContent']['username']);
        $this->assertNull($ok['structuredContent']['role']);
        $this->assertStringNotContainsString('SECRET-HASH', $ok['content'][0]['text']);

        $no = (new AccessUserSelfTool($this->userHelper(null)))->call([]);
        $this->assertTrue($no['isError']);
    }

    public function testUsersListValidatesTypes(): void
    {
        $tool = new AccessUsersListTool($this->em(), $this->perms(true));

        $this->assertSame('"active" must be a boolean.', $tool->call(['active' => 'yes'])['content'][0]['text']);
        $this->assertSame('"limit" must be an integer.', $tool->call(['limit' => '5'])['content'][0]['text']);
    }

    public function testCheckPermissionValidatesInput(): void
    {
        $tool = new AccessUserCheckPermissionTool($this->em(), $this->perms(true), $this->userHelper($this->user(1, 'me')));

        foreach ([[], ['permissions' => []], ['permissions' => ['']], ['permissions' => [1]], ['permissions' => 'lead:leads:view']] as $args) {
            $r = $tool->call($args);
            $this->assertTrue($r['isError'], json_encode($args));
            $this->assertSame('"permissions" must be a non-empty list of strings.', $r['content'][0]['text']);
        }
        $this->assertSame('"userId" must be an integer.', $tool->call(['permissions' => ['a:b:c'], 'userId' => '2'])['content'][0]['text']);
    }

    public function testCheckPermissionOnAnotherUserNeedsUsersView(): void
    {
        $tool = new AccessUserCheckPermissionTool($this->em(), $this->perms(false), $this->userHelper($this->user(1, 'me')));
        $r = $tool->call(['permissions' => ['lead:leads:view'], 'userId' => 2]);

        $this->assertTrue($r['isError']);
        $this->assertSame('You need user:users:view to check another user.', $r['content'][0]['text']);
    }

    public function testCheckPermissionDefaultsToSelfAndReturnsBooleans(): void
    {
        $p = $this->createMock(CorePermissions::class);
        $p->expects($this->once())->method('isGranted')
            ->with(['lead:leads:viewown', 'user:roles:view'], 'RETURN_ARRAY', $this->isInstanceOf(User::class), true)
            ->willReturn(['lead:leads:viewown' => 1, 'user:roles:view' => 0]);
        $tool = new AccessUserCheckPermissionTool($this->em(), $p, $this->userHelper($this->user(1, 'me')));

        $r = $tool->call(['permissions' => [' lead:leads:viewown ', 'user:roles:view', 'lead:leads:viewown']]);

        $this->assertFalse($r['isError']);
        $this->assertSame(1, $r['structuredContent']['userId']);
        $this->assertEquals((object) ['lead:leads:viewown' => true, 'user:roles:view' => false], $r['structuredContent']['permissions']);
    }

    public function testCheckPermissionUnknownTargetUser(): void
    {
        $repo = $this->createMock(EntityRepository::class);
        $repo->method('find')->willReturn(null);
        $tool = new AccessUserCheckPermissionTool($this->em($repo), $this->perms(true), $this->userHelper($this->user(1, 'me')));

        $this->assertSame('User not found.', $tool->call(['permissions' => ['a:b:c'], 'userId' => 99])['content'][0]['text']);
    }

    public function testUsersExportIsAdminOnly(): void
    {
        $defs = $this->createMock(AccessUserDefinition::class);
        $defs->expects($this->never())->method('exportAll');

        $plain = (new AccessUsersExportTool($defs, $this->userHelper($this->user(5, 'plain', $this->role(2, 'Editor')))))->call([]);
        $this->assertTrue($plain['isError']);
        $this->assertSame('Only an admin can export users.', $plain['content'][0]['text']);

        $anon = (new AccessUsersExportTool($defs, $this->userHelper(null)))->call([]);
        $this->assertTrue($anon['isError']);
    }

    public function testUsersExportAdminPassesRoleNameAndReturnsDefinition(): void
    {
        $defs = $this->createMock(AccessUserDefinition::class);
        $defs->expects($this->once())->method('exportAll')->with('Editor')->willReturn(['users' => [['username' => 'ana', 'passwordHash' => 'h']]]);
        $admin = $this->user(1, 'root', $this->role(1, 'Admin', true));

        $r = (new AccessUsersExportTool($defs, $this->userHelper($admin)))->call(['roleName' => 'Editor']);

        $this->assertFalse($r['isError']);
        $this->assertSame('ana', $r['structuredContent']['users'][0]['username']);
    }

    public function testExportToolsTurnDefinitionErrorsIntoToolErrors(): void
    {
        $roles = $this->createMock(AccessRoleDefinition::class);
        $roles->method('exportAll')->willThrowException(new AccessDefinitionException('Two roles share a name.', 409));
        $roles->method('export')->willThrowException(new AccessDefinitionException('Role "x" not found.', 404));
        $p = $this->perms(true);

        $all = (new AccessRolesExportTool($roles, $p))->call([]);
        $this->assertTrue($all['isError']);
        $this->assertSame('Two roles share a name.', $all['content'][0]['text']);

        $one = (new AccessRoleGetDefinitionTool($roles, $p))->call(['name' => 'x']);
        $this->assertSame('Role "x" not found.', $one['content'][0]['text']);
        $this->assertSame('"name" is required.', (new AccessRoleGetDefinitionTool($roles, $p))->call(['name' => ' '])['content'][0]['text']);
    }

    public function testCatalogReturnsPermissionsObject(): void
    {
        $roles = $this->createMock(AccessRoleDefinition::class);
        $roles->method('catalog')->willReturn(['lead:leads' => ['viewown', 'viewother']]);

        $r = (new AccessPermissionsCatalogTool($roles, $this->perms(true)))->call([]);

        $this->assertSame(['viewown', 'viewother'], $r['structuredContent']['permissions']->{'lead:leads'});
    }
}
