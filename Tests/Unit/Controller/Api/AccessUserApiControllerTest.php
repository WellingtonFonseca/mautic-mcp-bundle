<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Controller\Api;

use Mautic\UserBundle\Entity\Role;
use Mautic\UserBundle\Entity\User;
use MauticPlugin\MauticMcpBundle\Controller\Api\AccessUserApiController;
use MauticPlugin\MauticMcpBundle\Exception\AccessDefinitionException;
use MauticPlugin\MauticMcpBundle\Service\Access\AccessUserDefinition;
use MauticPlugin\MauticMcpBundle\Service\Confirmation\ConfirmationService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

#[Group('area:users-roles')]
#[Group('risk:CRITICO')]
class AccessUserApiControllerTest extends TestCase
{
    private function controller(AccessUserDefinition $users, bool $loggedIn = true, bool $admin = true): AccessUserApiController
    {
        $controller = new AccessUserApiController($users, $this->createMock(ConfirmationService::class));
        $storage    = new TokenStorage();
        if ($loggedIn) {
            $user = new User();
            $user->setUsername('AccessUserApiControllerTest · caller');
            $role = new Role();
            $role->setIsAdmin($admin);
            $user->setRole($role);
            $storage->setToken(new UsernamePasswordToken($user, 'main', []));
        }
        $container = new Container();
        $container->set('security.token_storage', $storage);
        $controller->setContainer($container);

        return $controller;
    }

    public function testNoLoggedUserIs401(): void
    {
        $users = $this->createMock(AccessUserDefinition::class);
        $users->expects($this->never())->method('exportAll');

        $this->assertSame(401, $this->controller($users, false)->definitionsAction(new Request())->getStatusCode());
        $this->assertSame(401, $this->controller($users, false)->resetAction(1)->getStatusCode());
    }

    public function testExportIsAdminOnly(): void
    {
        $users = $this->createMock(AccessUserDefinition::class);
        $users->expects($this->never())->method('exportAll');

        $this->assertSame(403, $this->controller($users, true, false)->definitionsAction(new Request())->getStatusCode());
    }

    public function testAdminExportPassesRoleNameAndHost(): void
    {
        $users = $this->createMock(AccessUserDefinition::class);
        $users->expects($this->once())->method('exportAll')->with('AccessUserApiControllerTest · role', $this->isType('string'))->willReturn(['users' => []]);

        $response = $this->controller($users)->definitionsAction(new Request(['roleName' => 'AccessUserApiControllerTest · role']));

        $this->assertSame(200, $response->getStatusCode());
    }

    #[DataProvider('badBodies')]
    public function testApplyRejectsBadBodyBeforeTouchingTheService(string $body): void
    {
        $users = $this->createMock(AccessUserDefinition::class);
        $users->expects($this->never())->method('apply');

        $this->assertSame(400, $this->controller($users)->applyAction(new Request([], [], [], [], [], [], $body))->getStatusCode());
    }

    public static function badBodies(): array
    {
        return [
            'not json'      => ['nope'],
            'no list'       => ['{"dryRun":true}'],
            'empty list'    => ['{"definitions":[]}'],
            'dryRun string' => ['{"definitions":[{"username":"a"}],"dryRun":"false"}'],
            'reset string'  => ['{"definitions":[{"username":"a"}],"sendReset":1}'],
        ];
    }

    public function testApplyDefaultsToDryRunWithoutReset(): void
    {
        $users = $this->createMock(AccessUserDefinition::class);
        $users->expects($this->once())->method('apply')->with([['username' => 'a']], true, false, $this->isInstanceOf(User::class), '')->willReturn(['applied' => false]);

        $this->assertSame(200, $this->controller($users)->applyAction(new Request([], [], [], [], [], [], '{"definitions":[{"username":"a"}]}'))->getStatusCode());
    }

    public function testActiveNeedsABoolean(): void
    {
        $users = $this->createMock(AccessUserDefinition::class);
        $users->expects($this->never())->method('act');

        $this->assertSame(400, $this->controller($users)->activeAction(new Request([], [], [], [], [], [], '{"active":"no"}'), 3)->getStatusCode());
    }

    public function testActiveDeleteResetDelegateAndServiceErrorKeepsItsStatus(): void
    {
        $users = $this->createMock(AccessUserDefinition::class);
        $users->method('act')->willReturnCallback(static function (int $id, string $action): array {
            if (404 === $id) {
                throw new AccessDefinitionException('No user with id 404.', 404);
            }

            return ['applied' => true, 'action' => $action];
        });
        $controller = $this->controller($users);

        $this->assertSame('active', json_decode((string) $controller->activeAction(new Request([], [], [], [], [], [], '{"active":false}'), 3)->getContent(), true)['action']);
        $this->assertSame('delete', json_decode((string) $controller->deleteAction(3)->getContent(), true)['action']);
        $this->assertSame('reset', json_decode((string) $controller->resetAction(3)->getContent(), true)['action']);
        $this->assertSame(404, $controller->deleteAction(404)->getStatusCode());
    }
}
