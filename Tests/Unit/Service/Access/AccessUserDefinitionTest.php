<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Service\Access;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Mautic\CoreBundle\Model\AuditLogModel;
use Mautic\UserBundle\Entity\Role;
use Mautic\UserBundle\Entity\User;
use Mautic\UserBundle\Model\UserModel;
use MauticPlugin\MauticMcpBundle\Exception\AccessDefinitionException;
use MauticPlugin\MauticMcpBundle\Service\Access\AccessGuard;
use MauticPlugin\MauticMcpBundle\Service\Access\AccessUserDefinition;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[Group('area:users-roles')]
#[Group('risk:CRITICO')]
class AccessUserDefinitionTest extends TestCase
{
    /** @var Role[] */
    private array $roles = [];
    /** @var User[] */
    private array $users = [];
    private MockObject&UserModel $userModel;
    private MockObject&AuditLogModel $audit;
    private MockObject&Connection $connection;
    private AccessUserDefinition $service;
    private string $hash;

    protected function setUp(): void
    {
        $this->hash       = password_hash('AccessUserDefinitionTest · secret', PASSWORD_BCRYPT);
        $this->userModel  = $this->createMock(UserModel::class);
        $this->audit      = $this->createMock(AuditLogModel::class);
        $this->connection = $this->createMock(Connection::class);

        $repoRole = $this->createMock(EntityRepository::class);
        $repoRole->method('findBy')->willReturnCallback(fn (array $c): array => array_values(array_filter($this->roles, static fn (Role $r): bool => !isset($c['name']) || $r->getName() === $c['name'])));
        $repoUser = $this->createMock(EntityRepository::class);
        $repoUser->method('findBy')->willReturnCallback(function (array $c): array {
            return array_values(array_filter($this->users, static function (User $u) use ($c): bool {
                foreach (['username', 'email', 'isPublished'] as $field) {
                    if (isset($c[$field])) {
                        $value = 'username' === $field ? $u->getUsername() : ('email' === $field ? $u->getEmail() : $u->isPublished());
                        if ($value !== $c[$field]) {
                            return false;
                        }
                    }
                }
                if (isset($c['role']) && !in_array($u->getRole(), $c['role'], true)) {
                    return false;
                }

                return true;
            }));
        });
        $repoUser->method('find')->willReturnCallback(function (int $id): ?User {
            foreach ($this->users as $u) {
                if ((int) $u->getId() === $id) {
                    return $u;
                }
            }

            return null;
        });
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnCallback(static fn (string $class) => Role::class === $class ? $repoRole : $repoUser);
        $em->method('getConnection')->willReturn($this->connection);

        $this->service = new AccessUserDefinition($em, $this->userModel, $this->audit, new AccessGuard());
    }

    private function role(string $name, bool $admin, int $id): Role
    {
        $role = new Role();
        $role->setName($name);
        $role->setIsAdmin($admin);
        (new \ReflectionProperty(Role::class, 'id'))->setValue($role, $id);
        $this->roles[] = $role;

        return $role;
    }

    private function user(int $id, string $username, ?Role $role, bool $active = true): User
    {
        $user = new User();
        $user->setUsername($username);
        $user->setEmail($username.'@example.test');
        $user->setFirstName('A');
        $user->setLastName('B');
        $user->setPassword($this->hash);
        $user->setIsPublished($active);
        if ($role) {
            $user->setRole($role);
        }
        (new \ReflectionProperty(User::class, 'id'))->setValue($user, $id);
        $this->users[] = $user;

        return $user;
    }

    private function def(string $username, string $hash = null): array
    {
        return [
            'format' => AccessUserDefinition::FORMAT, 'username' => $username, 'email' => $username.'@example.test',
            'firstName' => 'N', 'lastName' => 'L', 'roleName' => 'AccessUserDefinitionTest · role', 'active' => true,
            'passwordHash' => $hash ?? $this->hash,
        ];
    }

    public function testExportCarriesHashAndNeverTokensOrKeys(): void
    {
        $admin = $this->role('AccessUserDefinitionTest · role', true, 1);
        $this->user(1, 'AccessUserDefinitionTest · export', $admin);

        $out  = $this->service->exportAll('', 'https://src.test');
        $json = (string) json_encode($out);

        $this->assertSame(AccessUserDefinition::FORMAT_LIST, $out['format']);
        $this->assertSame($this->hash, $out['users'][0]['passwordHash']);
        $this->assertSame('AccessUserDefinitionTest · role', $out['users'][0]['roleName']);
        foreach (['plainPassword', 'confirmation', 'resetToken', 'apiKey', 'lastLogin'] as $forbidden) {
            $this->assertStringNotContainsStringIgnoringCase($forbidden, $json);
        }
    }

    public function testExportOfUnknownRoleIs404(): void
    {
        try {
            $this->service->exportAll('AccessUserDefinitionTest · none');
            $this->fail('expected 404');
        } catch (AccessDefinitionException $e) {
            $this->assertSame(404, $e->getStatus());
        }
    }

    public function testNonAdminCannotApplyOrAct(): void
    {
        $caller = $this->user(9, 'AccessUserDefinitionTest · plain', $this->role('AccessUserDefinitionTest · plainrole', false, 9));
        foreach ([fn () => $this->service->apply([$this->def('x')], false, false, $caller), fn () => $this->service->act(9, 'delete', $caller)] as $call) {
            try {
                $call();
                $this->fail('expected refusal');
            } catch (AccessDefinitionException $e) {
                $this->assertSame(403, $e->getStatus());
            }
        }
        $this->userModel->expects($this->never())->method('saveEntity');
    }

    public function testDryRunChangesNothing(): void
    {
        $role   = $this->role('AccessUserDefinitionTest · role', true, 1);
        $caller = $this->user(1, 'AccessUserDefinitionTest · admin', $role);
        $this->userModel->expects($this->never())->method('saveEntity');
        $this->audit->expects($this->never())->method('writeToLog');

        $out = $this->service->apply([$this->def('AccessUserDefinitionTest · new')], true, false, $caller);

        $this->assertFalse($out['applied']);
        $this->assertTrue($out['users'][0]['created']);
    }

    public function testApplyCreatesUserWithSameHashAndAudits(): void
    {
        $role   = $this->role('AccessUserDefinitionTest · role', true, 1);
        $caller = $this->user(1, 'AccessUserDefinitionTest · admin', $role);
        $saved  = null;
        $this->userModel->expects($this->once())->method('saveEntity')->willReturnCallback(function (User $u) use (&$saved): void {
            $saved = $u;
        });
        $this->userModel->expects($this->never())->method('sendResetEmail');
        $this->audit->expects($this->once())->method('writeToLog')->with($this->callback(static fn (array $l): bool => 'apply-users' === $l['action'] && ['AccessUserDefinitionTest · new'] === $l['details']['created'] && 'https://src.test' === $l['details']['source']));
        $this->connection->expects($this->once())->method('commit');

        $out = $this->service->apply([$this->def('AccessUserDefinitionTest · new')], false, false, $caller, 'https://src.test');

        $this->assertTrue($out['applied']);
        $this->assertSame($this->hash, $saved->getPassword(), 'hash goes as is, never re-hashed');
        $this->assertTrue(password_verify('AccessUserDefinitionTest · secret', $saved->getPassword()));
    }

    public function testSendResetOnlyForCreatedUsers(): void
    {
        $role   = $this->role('AccessUserDefinitionTest · role', true, 1);
        $caller = $this->user(1, 'AccessUserDefinitionTest · admin', $role);
        $this->userModel->expects($this->once())->method('sendResetEmail');

        $this->service->apply([$this->def('AccessUserDefinitionTest · new')], false, true, $caller);
    }

    public function testBadHashIsSkippedNotSaved(): void
    {
        $role   = $this->role('AccessUserDefinitionTest · role', true, 1);
        $caller = $this->user(1, 'AccessUserDefinitionTest · admin', $role);
        $this->userModel->expects($this->never())->method('saveEntity');

        $out = $this->service->apply([$this->def('AccessUserDefinitionTest · new', 'plain-text-password')], false, false, $caller);

        $this->assertTrue($out['users'][0]['skipped']);
    }

    public function testDuplicateUsernameInRequestIs400(): void
    {
        $role   = $this->role('AccessUserDefinitionTest · role', true, 1);
        $caller = $this->user(1, 'AccessUserDefinitionTest · admin', $role);

        try {
            $this->service->apply([$this->def('AccessUserDefinitionTest · dup'), $this->def('AccessUserDefinitionTest · DUP')], false, false, $caller);
            $this->fail('expected 400');
        } catch (AccessDefinitionException $e) {
            $this->assertSame(400, $e->getStatus());
        }
    }

    public function testCannotDeleteSelfNorDeactivateLastAdmin(): void
    {
        $role   = $this->role('AccessUserDefinitionTest · role', true, 1);
        $caller = $this->user(1, 'AccessUserDefinitionTest · admin', $role);
        $this->userModel->expects($this->never())->method('deleteEntity');
        $this->userModel->expects($this->never())->method('saveEntity');

        $out = $this->service->act(1, 'delete', $caller);
        $this->assertFalse($out['applied']);
        $this->assertContains('Cannot have your own user deleted.', $out['blockedBy']);
        $this->assertContains('Would leave no active admin user.', $out['blockedBy']);

        $other = $this->user(2, 'AccessUserDefinitionTest · other', $role);
        $this->users = [$other, $caller];
        $caller2 = $this->user(3, 'AccessUserDefinitionTest · inactive admin', $role, false);
        $this->users = [$caller2, $caller];
        $out = $this->service->act(1, 'active', $caller2, false);
        $this->assertFalse($out['applied']);
    }

    public function testDeleteDeactivateResetWorkAndAreAudited(): void
    {
        $role   = $this->role('AccessUserDefinitionTest · role', true, 1);
        $caller = $this->user(1, 'AccessUserDefinitionTest · admin', $role);
        $victim = $this->user(2, 'AccessUserDefinitionTest · victim', $role);
        $this->userModel->expects($this->once())->method('deleteEntity')->with($victim);
        $this->userModel->expects($this->once())->method('sendResetEmail')->with($victim);
        $this->userModel->expects($this->once())->method('saveEntity')->with($victim);
        $this->audit->expects($this->exactly(3))->method('writeToLog');

        $this->assertTrue($this->service->act(2, 'delete', $caller)['applied']);
        $this->assertTrue($this->service->act(2, 'reset', $caller)['applied']);
        $this->assertTrue($this->service->act(2, 'active', $caller, false)['applied']);
        $this->assertFalse($victim->isPublished());
    }

    public function testUnknownUserIs404(): void
    {
        $caller = $this->user(1, 'AccessUserDefinitionTest · admin', $this->role('AccessUserDefinitionTest · role', true, 1));

        try {
            $this->service->act(99, 'delete', $caller);
            $this->fail('expected 404');
        } catch (AccessDefinitionException $e) {
            $this->assertSame(404, $e->getStatus());
        }
    }
}
