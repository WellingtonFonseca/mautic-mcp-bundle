<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\AccessPatches;

use Mautic\UserBundle\Entity\User;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Access\AbstractAccessTool;
use MauticPlugin\MauticPatchesBundle\Exception\AccessDefinitionException;
use MauticPlugin\MauticPatchesBundle\Service\Access\AccessGuard;
use MauticPlugin\MauticPatchesBundle\Service\Access\AccessRoleDefinition;

/**
 * Shared by the role write tools (need the Patches plugin). They call the same services as the /api/access routes, so the guards
 * (admin only, no self-demotion, no last admin) and the audit entry are the API's. dryRun is true unless the caller says false.
 */
abstract class AbstractAccessWriteTool extends AbstractAccessTool
{
    public function annotations(): array
    {
        return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true];
    }

    /**
     * @param array<string, mixed> $args
     */
    protected function dryRun(array $args): ?bool
    {
        $dryRun = $args['dryRun'] ?? true;

        return is_bool($dryRun) ? $dryRun : null;
    }

    /**
     * Admin check to run BEFORE any role lookup, so a non-admin cannot learn whether a role exists.
     *
     * @return array<string, mixed>|null the error result, or null when the caller may write
     */
    protected function adminRefusal(AccessGuard $guard, ?User $caller): ?array
    {
        if (!$caller instanceof User) {
            return $this->error('Unauthorized.');
        }
        $refusal = $guard->writeRefusal((bool) $caller->isAdmin());

        return null === $refusal ? null : $this->error($refusal);
    }

    /**
     * @param array<int, mixed> $definitions
     *
     * @return array<string, mixed>
     */
    protected function apply(AccessRoleDefinition $roles, ?User $caller, array $definitions, string $mode, bool $dryRun, bool $strict, string $source): array
    {
        if (null === $caller) {
            return $this->error('Unauthorized.');
        }
        try {
            return $this->ok($roles->apply($definitions, $mode, $dryRun, $strict, $caller, $source));
        } catch (AccessDefinitionException $e) {
            return $this->error($e->getMessage());
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected static function dryRunProperty(): array
    {
        return ['type' => 'boolean', 'default' => true, 'description' => 'Default true: only reports what would change. false saves.'];
    }
}
