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
class AccessRoleGetDefinitionTool extends AbstractAccessTool
{
    public function __construct(private AccessRoleDefinition $roles, private CorePermissions $permissions)
    {
    }

    public function name(): string
    {
        return 'access_role_get_definition';
    }

    public function description(): string
    {
        return 'Export ONE role as a portable definition (name, description, isAdmin, permissions) by exact "name" (GET /api/access/roles/definition). Same format the apply tools read. Read-only: changes nothing. Needs user:roles:view.';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => ['name' => ['type' => 'string', 'description' => 'Exact role name.']],
            'required'             => ['name'],
            'additionalProperties' => false,
        ];
    }

    public function call(array $args): array
    {
        if (!$this->permissions->isGranted('user:roles:view')) {
            return $this->error('You need user:roles:view.');
        }
        if ($bad = $this->unknownArgs($args, ['name'])) {
            return $this->error($bad);
        }
        if (!isset($args['name']) || !is_string($args['name']) || '' === trim($args['name'])) {
            return $this->error('"name" is required.');
        }

        try {
            return $this->ok($this->roles->export($args['name']));
        } catch (AccessDefinitionException $e) {
            return $this->error($e->getMessage());
        }
    }
}
