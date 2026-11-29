<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Service\Access;

use MauticPlugin\MauticMcpBundle\Service\Access\AccessGuard;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('area:users-roles')]
#[Group('risk:CRITICO')]
class AccessGuardTest extends TestCase
{
    public function testOnlyAnAdminMayWriteRoles(): void
    {
        $guard = new AccessGuard();

        $this->assertNull($guard->writeRefusal(true));
        $this->assertSame('Only an admin can change roles.', $guard->writeRefusal(false));
    }

    public function testAdminCannotRemoveIsAdminFromOwnRole(): void
    {
        $this->assertSame(['Cannot remove isAdmin from your own role.'], (new AccessGuard())->adminRoleBlockers(true, false, 2, 2));
    }

    public function testChangeThatLeavesNoActiveAdminIsBlocked(): void
    {
        $this->assertSame(['Would leave no active admin user.'], (new AccessGuard())->adminRoleBlockers(true, true, 1, 0));
    }

    public function testBothBlockersCanComeTogether(): void
    {
        $this->assertCount(2, (new AccessGuard())->adminRoleBlockers(true, false, 1, 0));
    }

    public function testSafeChangeAndInstanceWithoutAdminsHaveNoBlockers(): void
    {
        $guard = new AccessGuard();

        $this->assertSame([], $guard->adminRoleBlockers(true, true, 2, 1));
        $this->assertSame([], $guard->adminRoleBlockers(false, false, 0, 0));
    }

    public function testUserCannotRemoveItselfNorTheLastActiveAdmin(): void
    {
        $guard = new AccessGuard();

        $this->assertSame(['Cannot have your own user deleted.'], $guard->userRemovalBlockers(true, 'deleted', false, 3));
        $this->assertSame(['Would leave no active admin user.'], $guard->userRemovalBlockers(false, 'deactivated', true, 1));
        $this->assertCount(2, $guard->userRemovalBlockers(true, 'deactivated', true, 1));
        $this->assertSame([], $guard->userRemovalBlockers(false, 'deleted', true, 2));
        $this->assertSame([], $guard->userRemovalBlockers(false, 'deleted', false, 1));
    }
}
