<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Access;

use Mautic\UserBundle\Entity\User;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Access\AbstractAccessTool;
use MauticPlugin\MauticMcpBundle\Exception\AccessDefinitionException;
use MauticPlugin\MauticMcpBundle\Service\Access\AccessGuard;
use MauticPlugin\MauticMcpBundle\Service\Access\AccessRoleDefinition;

/**
 * Shared by the role write tools (need the MCP plugin). They call the same services as the /api/access routes, so the guards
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
        return ['type' => 'boolean', 'default' => true, 'description' => 'Default true: only reports what would change, and the report carries a "confirmation" key (valid 7 days): confirm_action with that key and "sim" applies it. false saves directly, without a key.'];
    }

    /**
     * Explicit role definition schema (permissions: bundle:level => list of names), so strict consumers accept it.
     *
     * @return array<string, mixed>
     */
    protected static function roleDefinitionSchema(string $description): array
    {
        return [
            'type'                 => 'object',
            'description'          => $description,
            'properties'           => [
                'format'      => ['type' => 'string', 'enum' => [AccessRoleDefinition::FORMAT]],
                'name'        => ['type' => 'string'],
                'description' => ['type' => 'string'],
                'isAdmin'     => ['type' => 'boolean'],
                'permissions' => [
                    'type'                 => 'object',
                    'description'          => 'JSON-encoded object string: keys are bundle:level, values are lists of permission names, e.g. {"user:users":["view","edit"]}.',
                    'additionalProperties' => ['type' => 'array', 'items' => ['type' => 'string']],
                ],
            ],
            'additionalProperties' => false,
        ];
    }
}
