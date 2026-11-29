<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\AccessPatches;

use Mautic\CoreBundle\Helper\UserHelper;
use MauticPlugin\MauticPatchesBundle\Exception\AccessDefinitionException;
use MauticPlugin\MauticPatchesBundle\Service\Access\AccessGuard;
use MauticPlugin\MauticPatchesBundle\Service\Access\AccessRoleDefinition;

class AccessRoleUpdateTool extends AbstractAccessWriteTool
{
    public function __construct(private AccessRoleDefinition $roles, private AccessGuard $guard, private UserHelper $userHelper)
    {
    }

    public function name(): string
    {
        return 'access_role_update';
    }

    public function description(): string
    {
        return 'WRITES roles: changes an EXISTING role found by exact "name" (renaming is not supported). Fields you omit keep their current value (isAdmin included: on an admin role, giving a non-empty "permissions" without isAdmin=false is an error, because an admin role has no permission matrix); "permissions", when given, REPLACES the whole matrix (permissions not listed are removed). dryRun is true by default: saves nothing and returns the report. Same guards (cannot remove isAdmin from your own role, cannot leave no active admin) and audit entry as the apply tools. Admin caller only.';
    }

    public function annotations(): array
    {
        return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true];
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'name'        => ['type' => 'string', 'description' => 'Exact name of the role to change.'],
                'description' => ['type' => 'string'],
                'isAdmin'     => ['type' => 'boolean'],
                'permissions' => ['type' => 'object', 'description' => 'bundle:level => list of names; replaces the whole matrix.'],
                'dryRun'      => self::dryRunProperty(),
            ],
            'required'             => ['name'],
            'additionalProperties' => false,
        ];
    }

    public function call(array $args): array
    {
        if ($bad = $this->unknownArgs($args, ['name', 'description', 'isAdmin', 'permissions', 'dryRun'])) {
            return $this->error($bad);
        }
        $dryRun = $this->dryRun($args);
        if (!is_string($args['name'] ?? null) || '' === trim($args['name']) || null === $dryRun) {
            return $this->error('"name" is required; dryRun must be a boolean.');
        }
        if (null !== ($refusal = $this->adminRefusal($this->guard, $this->userHelper->getUser()))) {
            return $refusal;
        }
        try {
            $definition = $this->roles->export($args['name']);
        } catch (AccessDefinitionException $e) {
            return $this->error($e->getMessage());
        }
        $definition['permissions'] = (array) $definition['permissions'];
        foreach (['description', 'isAdmin', 'permissions'] as $field) {
            if (array_key_exists($field, $args)) {
                $definition[$field] = $args[$field];
            }
        }

        if ((bool) $definition['isAdmin'] && [] !== (array) ($args['permissions'] ?? [])) {
            return $this->error('Role "'.$definition['name'].'" is an admin role: it has no permission matrix, so "permissions" would be ignored. Send isAdmin=false together with the permissions, or drop "permissions".');
        }

        return $this->apply($this->roles, $this->userHelper->getUser(), [$definition], AccessRoleDefinition::MODE_REPLACE, $dryRun, false, 'mcp:access_role_update');
    }
}
