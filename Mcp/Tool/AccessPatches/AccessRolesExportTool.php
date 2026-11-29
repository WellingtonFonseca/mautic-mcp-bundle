<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\AccessPatches;

use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Access\AbstractAccessTool;
use MauticPlugin\MauticPatchesBundle\Exception\AccessDefinitionException;
use MauticPlugin\MauticPatchesBundle\Service\Access\AccessRoleDefinition;

/**
 * Needs the Patches plugin; registered in Config/services.php only when it exists.
 */
class AccessRolesExportTool extends AbstractAccessTool
{
    public function __construct(private AccessRoleDefinition $roles, private CorePermissions $permissions)
    {
    }

    public function name(): string
    {
        return 'access_roles_export';
    }

    public function description(): string
    {
        return 'Export ALL roles as one portable JSON (format, exportedAt, roles[] with name, description, isAdmin, permissions) to copy them to another Mautic (GET /api/access/roles/definitions). Read-only: changes nothing. Needs user:roles:view. Fails if two roles share a name.';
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

        try {
            return $this->ok($this->roles->exportAll());
        } catch (AccessDefinitionException $e) {
            return $this->error($e->getMessage());
        }
    }
}
