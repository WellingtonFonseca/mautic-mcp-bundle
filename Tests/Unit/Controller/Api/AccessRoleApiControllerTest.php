<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Controller\Api;

use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use MauticPlugin\MauticMcpBundle\Controller\Api\AccessRoleApiController;
use MauticPlugin\MauticMcpBundle\Exception\AccessDefinitionException;
use MauticPlugin\MauticMcpBundle\Service\Access\AccessRoleDefinition;
use MauticPlugin\MauticMcpBundle\Service\Confirmation\ConfirmationService;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

#[Group('area:users-roles')]
#[Group('risk:CRITICO')]
class AccessRoleApiControllerTest extends TestCase
{
    private function controller(AccessRoleDefinition $roles, bool $granted): AccessRoleApiController
    {
        $security = $this->createMock(CorePermissions::class);
        $security->method('isGranted')->with('user:roles:view')->willReturn($granted);

        return new AccessRoleApiController($roles, $security, $this->createMock(ConfirmationService::class));
    }

    public function testReadingNeedsUserRolesView(): void
    {
        $roles = $this->createMock(AccessRoleDefinition::class);
        $roles->expects($this->never())->method('catalog');
        $roles->expects($this->never())->method('export');
        $controller = $this->controller($roles, false);

        $this->assertSame(403, $controller->permissionsAction()->getStatusCode());
        $this->assertSame(403, $controller->definitionAction(new Request(['name' => 'x']))->getStatusCode());
        $this->assertSame(403, $controller->definitionsAction(new Request())->getStatusCode());
    }

    public function testCatalogAndDefinitionAreReturned(): void
    {
        $roles = $this->createMock(AccessRoleDefinition::class);
        $roles->method('catalog')->willReturn(['lead:leads' => ['full']]);
        $roles->method('export')->with('AccessRoleApiControllerTest · role')->willReturn(['name' => 'AccessRoleApiControllerTest · role']);
        $controller = $this->controller($roles, true);

        $this->assertSame(['permissions' => ['lead:leads' => ['full']]], json_decode((string) $controller->permissionsAction()->getContent(), true));
        $this->assertSame('AccessRoleApiControllerTest · role', json_decode((string) $controller->definitionAction(new Request(['name' => 'AccessRoleApiControllerTest · role']))->getContent(), true)['name']);
    }

    public function testServiceExceptionBecomesErrorWithItsStatus(): void
    {
        $roles = $this->createMock(AccessRoleDefinition::class);
        $roles->method('export')->willThrowException(new AccessDefinitionException('No role named "x".', 404));

        $response = $this->controller($roles, true)->definitionAction(new Request(['name' => 'x']));

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame(404, json_decode((string) $response->getContent(), true)['errors'][0]['code']);
    }

    /**
     * @dataProvider badBodies
     */
    public function testApplyRejectsBadBodyBeforeTouchingTheService(string $body): void
    {
        $roles = $this->createMock(AccessRoleDefinition::class);
        $roles->expects($this->never())->method('apply');

        $response = $this->controller($roles, true)->applyAction(new Request([], [], [], [], [], [], $body));

        $this->assertSame(400, $response->getStatusCode());
    }

    public static function badBodies(): array
    {
        return [
            'not json'       => ['nope'],
            'no definition'  => ['{"mode":"replace"}'],
            'empty list'     => ['{"definitions":[]}'],
            'dryRun string'  => ['{"definition":{"name":"a"},"dryRun":"false"}'],
            'strict integer' => ['{"definition":{"name":"a"},"strict":1}'],
        ];
    }
}
