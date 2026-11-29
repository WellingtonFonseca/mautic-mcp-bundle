<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Mcp\Tool;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Mautic\ApiBundle\Entity\oAuth2\Client;
use Mautic\CoreBundle\Helper\UserHelper;
use Mautic\UserBundle\Entity\Role;
use Mautic\UserBundle\Entity\User;
use Mautic\UserBundle\Model\RoleModel;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Access\AccessDiffTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Access\AccessRoleApplyDefinitionTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Access\AccessRoleCreateTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Access\AccessRoleDeleteTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Access\AccessRolesApplyAllTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Access\AccessRoleUpdateTool;
use MauticPlugin\MauticMcpBundle\Exception\AccessDefinitionException;
use MauticPlugin\MauticMcpBundle\Service\Access\AccessGuard;
use MauticPlugin\MauticMcpBundle\Service\Access\AccessRoleDefinition;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('area:mcp')]
#[Group('risk:CRITICO')]
class AccessWriteToolsTest extends TestCase
{
    private function role(int $id, string $name, bool $admin = false): Role
    {
        $r = $this->getMockBuilder(Role::class)->onlyMethods(['getId'])->getMock();
        $r->method('getId')->willReturn($id);
        $r->setName($name);
        $r->setIsAdmin($admin);

        return $r;
    }

    private function user(int $id, Role $role): User
    {
        $u = $this->getMockBuilder(User::class)->onlyMethods(['getId'])->getMock();
        $u->method('getId')->willReturn($id);
        $u->setUsername('u'.$id);
        $u->setRole($role);

        return $u;
    }

    private function admin(): User
    {
        return $this->user(1, $this->role(1, 'Admin', true));
    }

    private function plain(): User
    {
        return $this->user(2, $this->role(2, 'Editor'));
    }

    private function helper(?User $u): UserHelper
    {
        $h = $this->createMock(UserHelper::class);
        $h->method('getUser')->willReturn($u);

        return $h;
    }

    /** @return AccessRoleDefinition&\PHPUnit\Framework\MockObject\MockObject */
    private function defs(): AccessRoleDefinition
    {
        return $this->createMock(AccessRoleDefinition::class);
    }

    private function text(array $r): string
    {
        return $r['content'][0]['text'];
    }

    /**
     * @param array<string, array<int, object>> $byClass
     */
    private function em(array $byClass): EntityManagerInterface
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnCallback(function (string $class) use ($byClass) {
            $repo = $this->createMock(EntityRepository::class);
            $items = $byClass[$class] ?? [];
            $repo->method('findBy')->willReturn($items);
            $repo->method('findOneBy')->willReturn($items[0] ?? null);

            return $repo;
        });

        return $em;
    }

    /** @return array<string, array{0: callable(?User, AccessRoleDefinition): object, 1: array<string, mixed>}> */
    public static function writeToolsProvider(): array
    {
        $def = ['name' => 'X', 'permissions' => []];

        return [
            'apply one' => [fn (UserHelper $h, AccessRoleDefinition $d) => new AccessRoleApplyDefinitionTool($d, $h), ['definition' => $def]],
            'apply all' => [fn (UserHelper $h, AccessRoleDefinition $d) => new AccessRolesApplyAllTool($d, $h), ['definitions' => [$def]]],
            'diff'      => [fn (UserHelper $h, AccessRoleDefinition $d) => new AccessDiffTool($d, $h), ['definitions' => [$def]]],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('writeToolsProvider')]
    public function testApplyToolsDefaultToDryRunAndPassCallerAndSource(callable $make, array $args): void
    {
        $caller = $this->admin();
        $d      = $this->defs();
        $d->expects($this->once())->method('apply')
            ->with($this->isType('array'), 'replace', true, false, $caller, '')
            ->willReturn(['changed' => false]);

        $r = $make($this->helper($caller), $d)->call($args);

        $this->assertFalse($r['isError']);
        $this->assertFalse($r['structuredContent']['changed']);
    }

    public function testApplyOneSavesOnlyWhenDryRunIsExplicitlyFalseAndForwardsModeStrictSource(): void
    {
        $caller = $this->admin();
        $d      = $this->defs();
        $d->expects($this->once())->method('apply')->with([['name' => 'X']], 'merge', false, true, $caller, 'prod')->willReturn([]);

        $r = (new AccessRoleApplyDefinitionTool($d, $this->helper($caller)))->call(['definition' => ['name' => 'X'], 'mode' => 'merge', 'dryRun' => false, 'strict' => true, 'source' => 'prod']);

        $this->assertFalse($r['isError']);
    }

    public function testDiffForcesDryRunAndReplaceModeAndHasNoDryRunArgument(): void
    {
        $caller = $this->admin();
        $d      = $this->defs();
        $d->expects($this->once())->method('apply')->with($this->anything(), 'replace', true, false, $caller, '')->willReturn([]);
        $tool = new AccessDiffTool($d, $this->helper($caller));

        $this->assertTrue($tool->annotations()['readOnlyHint']);
        $this->assertStringContainsString('Unknown argument: dryRun', $this->text($tool->call(['definitions' => [['name' => 'X']], 'dryRun' => false])));
        $this->assertFalse($tool->call(['definitions' => [['name' => 'X']]])['isError']);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('writeToolsProvider')]
    public function testApplyToolsRefuseAnonymousCaller(callable $make, array $args): void
    {
        $d = $this->defs();
        $d->expects($this->never())->method('apply');

        $r = $make($this->helper(null), $d)->call($args);

        $this->assertTrue($r['isError']);
        $this->assertSame('Unauthorized.', $this->text($r));
    }

    public function testApplyToolsTurnDefinitionErrorsIntoToolErrors(): void
    {
        $d = $this->defs();
        $d->method('apply')->willThrowException(new AccessDefinitionException('Only an admin can change roles.', 403));

        $r = (new AccessRoleApplyDefinitionTool($d, $this->helper($this->plain())))->call(['definition' => ['name' => 'X']]);

        $this->assertTrue($r['isError']);
        $this->assertSame('Only an admin can change roles.', $this->text($r));
    }

    public function testApplyToolsValidateInput(): void
    {
        $d    = $this->defs();
        $d->expects($this->never())->method('apply');
        $one  = new AccessRoleApplyDefinitionTool($d, $this->helper($this->admin()));
        $all  = new AccessRolesApplyAllTool($d, $this->helper($this->admin()));

        $this->assertTrue($one->call([])['isError']);
        $this->assertTrue($one->call(['definition' => ['name' => 'X'], 'dryRun' => 'false'])['isError']);
        $this->assertTrue($one->call(['definition' => ['name' => 'X'], 'strict' => 1])['isError']);
        $this->assertSame('Unknown argument: foo.', $this->text($one->call(['definition' => [], 'foo' => 1])));
        $this->assertTrue($all->call(['definitions' => []])['isError']);
        $this->assertTrue($all->call(['definitions' => 'x'])['isError']);
    }

    public function testCreateRefusesNonAdminBeforeAnyLookup(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->never())->method('getRepository');
        $d = $this->defs();
        $d->expects($this->never())->method('apply');

        $r = (new AccessRoleCreateTool($d, $em, new AccessGuard(), $this->helper($this->plain())))->call(['name' => 'New']);

        $this->assertSame('Only an admin can change roles.', $this->text($r));
    }

    public function testCreateRefusesExistingNameAndDryRunsByDefault(): void
    {
        $d = $this->defs();
        $d->expects($this->never())->method('apply');
        $dup = new AccessRoleCreateTool($d, $this->em([Role::class => [$this->role(5, 'Dup')]]), new AccessGuard(), $this->helper($this->admin()));
        $this->assertStringContainsString('already exists', $this->text($dup->call(['name' => ' Dup '])));

        $caller = $this->admin();
        $d2     = $this->defs();
        $d2->expects($this->once())->method('apply')->with(
            [['name' => 'New', 'description' => '', 'isAdmin' => false, 'permissions' => ['lead:leads' => ['viewown']]]],
            'replace',
            true,
            false,
            $caller,
            'mcp:access_role_create'
        )->willReturn(['created' => true]);
        $r = (new AccessRoleCreateTool($d2, $this->em([]), new AccessGuard(), $this->helper($caller)))->call(['name' => 'New', 'permissions' => ['lead:leads' => ['viewown']]]);
        $this->assertTrue($r['structuredContent']['created']);
    }

    public function testUpdateRefusesNonAdminBeforeExport(): void
    {
        $d = $this->defs();
        $d->expects($this->never())->method('export');
        $d->expects($this->never())->method('apply');

        $r = (new AccessRoleUpdateTool($d, new AccessGuard(), $this->helper($this->plain())))->call(['name' => 'Editor']);

        $this->assertSame('Only an admin can change roles.', $this->text($r));
    }

    public function testUpdateMergesOmittedFieldsFromExportAndReplacesMatrix(): void
    {
        $caller = $this->admin();
        $d      = $this->defs();
        $d->method('export')->with('Editor')->willReturn(['name' => 'Editor', 'description' => 'old', 'isAdmin' => false, 'permissions' => ['a:b' => ['x']]]);
        $d->expects($this->once())->method('apply')->with(
            [['name' => 'Editor', 'description' => 'new', 'isAdmin' => false, 'permissions' => ['a:b' => ['x']]]],
            'replace',
            false,
            false,
            $caller,
            'mcp:access_role_update'
        )->willReturn([]);

        $r = (new AccessRoleUpdateTool($d, new AccessGuard(), $this->helper($caller)))->call(['name' => 'Editor', 'description' => 'new', 'dryRun' => false]);

        $this->assertFalse($r['isError']);
    }

    public function testUpdateAdminRoleWithPermissionsWithoutIsAdminFalseIsAnError(): void
    {
        $d = $this->defs();
        $d->method('export')->willReturn(['name' => 'Admin', 'description' => '', 'isAdmin' => true, 'permissions' => []]);
        $d->expects($this->never())->method('apply');

        $r = (new AccessRoleUpdateTool($d, new AccessGuard(), $this->helper($this->admin())))->call(['name' => 'Admin', 'permissions' => ['a:b' => ['x']]]);

        $this->assertTrue($r['isError']);
        $this->assertStringContainsString('admin role', $this->text($r));
    }

    public function testUpdateUnknownRoleIsToolError(): void
    {
        $d = $this->defs();
        $d->method('export')->willThrowException(new AccessDefinitionException('No role named "Zed".', 404));

        $r = (new AccessRoleUpdateTool($d, new AccessGuard(), $this->helper($this->admin())))->call(['name' => 'Zed']);

        $this->assertSame('No role named "Zed".', $this->text($r));
    }

    private function deleteTool(?User $caller, array $roles, array $usersWithRole, array $activeUsers, ?RoleModel $model = null, array $clients = []): AccessRoleDeleteTool
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnCallback(function (string $class) use ($roles, $usersWithRole, $activeUsers, $clients) {
            $repo = $this->createMock(EntityRepository::class);
            if (Role::class === $class) {
                $repo->method('findBy')->willReturn($roles);
            } elseif (Client::class === $class) {
                $repo->method('findBy')->willReturn($clients);
            } else {
                $repo->method('findBy')->willReturnCallback(fn (array $c) => isset($c['role']) ? $usersWithRole : $activeUsers);
            }

            return $repo;
        });

        return new AccessRoleDeleteTool($em, $model ?? $this->createMock(RoleModel::class), new AccessGuard(), $this->helper($caller));
    }

    public function testDeleteNeverDeletesForNonAdminOrWrongConfirmation(): void
    {
        $model = $this->createMock(RoleModel::class);
        $model->expects($this->never())->method('deleteEntity');
        $target = $this->role(7, 'Old');

        $plain = $this->deleteTool($this->plain(), [$target], [], [], $model)->call(['name' => 'Old', 'confirmName' => 'Old', 'dryRun' => false]);
        $this->assertSame('Only an admin can change roles.', $this->text($plain));

        $anon = $this->deleteTool(null, [$target], [], [], $model)->call(['name' => 'Old', 'confirmName' => 'Old', 'dryRun' => false]);
        $this->assertSame('Unauthorized.', $this->text($anon));

        $admin = $this->admin();
        $tool  = $this->deleteTool($admin, [$target], [], [$admin], $model);
        $this->assertSame('"confirmName" must equal "name".', $this->text($tool->call(['name' => 'Old', 'confirmName' => 'old', 'dryRun' => false])));
        $this->assertTrue($tool->call(['name' => 'Old', 'dryRun' => false])['isError']);
    }

    public function testDeleteDryRunByDefaultReportsAndDeletesNothing(): void
    {
        $model = $this->createMock(RoleModel::class);
        $model->expects($this->never())->method('deleteEntity');
        $admin = $this->admin();

        $r = $this->deleteTool($admin, [$this->role(7, 'Old')], [], [$admin], $model)->call(['name' => 'Old', 'confirmName' => 'Old']);

        $this->assertFalse($r['isError']);
        $this->assertTrue($r['structuredContent']['dryRun']);
        $this->assertFalse($r['structuredContent']['deleted']);
        $this->assertSame([], $r['structuredContent']['blockedBy']);
    }

    public function testDeleteRealRunDeletesOnceWhenNoBlockers(): void
    {
        $target = $this->role(7, 'Old');
        $model  = $this->createMock(RoleModel::class);
        $model->expects($this->once())->method('deleteEntity')->with($target);
        $admin = $this->admin();

        $r = $this->deleteTool($admin, [$target], [], [$admin], $model)->call(['name' => 'Old', 'confirmName' => 'Old', 'dryRun' => false]);

        $this->assertTrue($r['structuredContent']['deleted']);
    }

    public function testDeleteBlockedWhenUsersStillHaveTheRole(): void
    {
        $model = $this->createMock(RoleModel::class);
        $model->expects($this->never())->method('deleteEntity');
        $admin = $this->admin();

        $r = $this->deleteTool($admin, [$this->role(7, 'Old')], [$this->plain()], [$admin], $model)->call(['name' => 'Old', 'confirmName' => 'Old', 'dryRun' => false]);

        $this->assertFalse($r['structuredContent']['deleted']);
        $this->assertStringContainsString('1 user(s) still have this role', $r['structuredContent']['blockedBy'][0]);
    }

    public function testDeleteDryRunBlockedByApiCredentialListsItsName(): void
    {
        $model = $this->createMock(RoleModel::class);
        $model->expects($this->never())->method('deleteEntity');
        $admin  = $this->admin();
        $client = new Client();
        $client->setName('Integration ERP');

        $r = $this->deleteTool($admin, [$this->role(7, 'Old')], [], [$admin], $model, [$client])->call(['name' => 'Old', 'confirmName' => 'Old']);

        $this->assertFalse($r['isError']);
        $this->assertFalse($r['structuredContent']['deleted']);
        $this->assertStringContainsString('API credential(s) still use this role: Integration ERP', implode('|', $r['structuredContent']['blockedBy']));
    }

    public function testDeleteOwnAdminRoleIsBlockedEvenInRealRun(): void
    {
        $model = $this->createMock(RoleModel::class);
        $model->expects($this->never())->method('deleteEntity');
        $adminRole = $this->role(1, 'Admin', true);
        $admin     = $this->user(1, $adminRole);

        $r = $this->deleteTool($admin, [$adminRole], [], [$admin], $model)->call(['name' => 'Admin', 'confirmName' => 'Admin', 'dryRun' => false]);

        $blocked = implode('|', $r['structuredContent']['blockedBy']);
        $this->assertFalse($r['structuredContent']['deleted']);
        $this->assertStringContainsString('Cannot remove isAdmin from your own role.', $blocked);
        $this->assertStringContainsString('Would leave no active admin user.', $blocked);
    }

    public function testDeleteAmbiguousOrMissingRoleName(): void
    {
        $admin = $this->admin();

        $none = $this->deleteTool($admin, [], [], [$admin])->call(['name' => 'Zed', 'confirmName' => 'Zed']);
        $this->assertSame('No role named "Zed".', $this->text($none));

        $two = $this->deleteTool($admin, [$this->role(3, 'Dup'), $this->role(4, 'Dup')], [], [$admin])->call(['name' => 'Dup', 'confirmName' => 'Dup', 'dryRun' => false]);
        $this->assertStringContainsString('Two roles are named', $this->text($two));
    }

    public function testWriteToolAnnotationsWarnWhereDestructive(): void
    {
        $d = $this->defs();
        $h = $this->helper($this->admin());
        $em = $this->em([]);
        $g = new AccessGuard();

        $this->assertTrue((new AccessRoleDeleteTool($em, $this->createMock(RoleModel::class), $g, $h))->annotations()['destructiveHint']);
        $this->assertTrue((new AccessRoleApplyDefinitionTool($d, $h))->annotations()['destructiveHint']);
        $this->assertFalse((new AccessRoleCreateTool($d, $em, $g, $h))->annotations()['destructiveHint']);
        $this->assertFalse((new AccessRoleCreateTool($d, $em, $g, $h))->annotations()['readOnlyHint']);
    }
}
