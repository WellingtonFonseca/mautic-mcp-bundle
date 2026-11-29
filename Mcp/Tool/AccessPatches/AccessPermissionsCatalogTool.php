<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\AccessPatches;

use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Access\AbstractAccessTool;
use MauticPlugin\MauticPatchesBundle\Service\Access\AccessRoleDefinition;

/**
 * Needs the Patches plugin (AccessRoleDefinition); registered in Config/services.php only when it exists.
 */
class AccessPermissionsCatalogTool extends AbstractAccessTool
{
    public function __construct(private AccessRoleDefinition $roles, private CorePermissions $permissions)
    {
    }

    public function name(): string
    {
        return 'access_permissions_catalog';
    }

    public function description(): string
    {
        return 'Catalog of the permissions this Mautic accepts in a role: "bundle:level" => list of permission names (GET /api/access/permissions). Only enabled plugins appear. Read-only: changes nothing. Needs user:roles:view.';
    }

    public function inputSchema(): array
    {
        return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
    }

    public function call(array $args): array
    {
        if (!$this->permissions->isGranted('user:roles:view')) {
            return $this->error('You need user:roles:view.');
        }
        if ($bad = $this->unknownArgs($args, [])) {
            return $this->error($bad);
        }

        return $this->ok(['permissions' => (object) $this->roles->catalog()]);
    }
}
