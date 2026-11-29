<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Service\Access;

/**
 * The guards of the new /api/access routes (and, later, of the MCP tools that call the same services). They only answer; the callers
 * decide what to do with the messages. They run in a dryRun too, so a dryRun report already says what would be refused.
 */
final class AccessGuard
{
    /** Writing roles (and users, later) is for an admin only: a role editor could otherwise give their own role isAdmin. */
    public function writeRefusal(bool $callerIsAdmin): ?string
    {
        return $callerIsAdmin ? null : 'Only an admin can change roles.';
    }

    /**
     * @param bool $callerRoleStaysAdmin whether the caller's own role is still an admin role after the change
     *
     * @return string[]
     */
    public function adminRoleBlockers(bool $callerIsAdmin, bool $callerRoleStaysAdmin, int $activeAdminsBefore, int $activeAdminsAfter): array
    {
        $blockers = [];

        if ($callerIsAdmin && !$callerRoleStaysAdmin) {
            $blockers[] = 'Cannot remove isAdmin from your own role.';
        }
        if ($activeAdminsBefore > 0 && 0 === $activeAdminsAfter) {
            $blockers[] = 'Would leave no active admin user.';
        }

        return $blockers;
    }

    /**
     * Deleting or deactivating a user: not yourself, not the last active admin.
     *
     * @return string[]
     */
    public function userRemovalBlockers(bool $isSelf, string $verb, bool $targetIsActiveAdmin, int $activeAdmins): array
    {
        $blockers = [];
        if ($isSelf) {
            $blockers[] = sprintf('Cannot have your own user %s.', $verb);
        }
        if ($targetIsActiveAdmin && $activeAdmins <= 1) {
            $blockers[] = 'Would leave no active admin user.';
        }

        return $blockers;
    }
}
