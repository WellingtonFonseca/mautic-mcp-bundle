<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Access;

use Mautic\CoreBundle\Helper\UserHelper;
use MauticPlugin\MauticMcpBundle\Service\Access\AccessRoleDefinition;

class AccessDiffTool extends AbstractAccessWriteTool
{
    public function __construct(private AccessRoleDefinition $roles, private UserHelper $userHelper)
    {
    }

    public function name(): string
    {
        return 'access_diff';
    }

    public function description(): string
    {
        return 'Compare role definitions from another instance with the roles here, in "replace" mode: what an apply would create, add and remove (same report as the apply tools, with dryRun FORCED true). Read-only: saves nothing, writes no audit entry. The report covers ONLY the supplied roles: roles that exist only on this instance are NOT listed, so an all-clean report does not prove the instances are equal (compare role names with the role list tool). For each supplied role, it matches only when changed=false AND unknownPermissions is empty (permissions this instance does not know are skipped, so empty added/removed alone does not prove a match). Admin caller only (same guard as apply).';
    }

    public function annotations(): array
    {
        return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true];
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'definitions' => ['type' => 'array', 'items' => self::roleDefinitionSchema('One role definition.'), 'minItems' => 1, 'description' => 'Role definitions from the other instance (access_roles_export "roles", or one access_role_get_definition result).'],
            ],
            'required'             => ['definitions'],
            'additionalProperties' => false,
        ];
    }

    public function call(array $args): array
    {
        if ($bad = $this->unknownArgs($args, ['definitions'])) {
            return $this->error($bad);
        }
        if (!is_array($args['definitions'] ?? null) || [] === $args['definitions']) {
            return $this->error('"definitions" must be a non-empty list.');
        }

        return $this->apply($this->roles, $this->userHelper->getUser(), array_values($args['definitions']), AccessRoleDefinition::MODE_REPLACE, true, false, '');
    }
}
