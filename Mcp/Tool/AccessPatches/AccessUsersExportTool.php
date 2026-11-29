<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\AccessPatches;

use Mautic\CoreBundle\Helper\UserHelper;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Access\AbstractAccessTool;
use MauticPlugin\MauticPatchesBundle\Exception\AccessDefinitionException;
use MauticPlugin\MauticPatchesBundle\Service\Access\AccessUserDefinition;

/**
 * Needs the Patches plugin; registered in Config/services.php only when it exists.
 */
class AccessUsersExportTool extends AbstractAccessTool
{
    public function __construct(private AccessUserDefinition $users, private UserHelper $userHelper)
    {
    }

    public function name(): string
    {
        return 'access_users_export';
    }

    public function description(): string
    {
        return 'Export users as one portable JSON to clone them to another Mautic (GET /api/access/users/definitions): username, e-mail, names, role name, active and passwordHash (the stored hash, so the clone keeps the same password). Optional "roleName" limits to one role. Read-only: changes nothing. ADMIN ONLY because of the hashes. Never returns plain passwords, tokens or API keys.';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => ['roleName' => ['type' => 'string', 'description' => 'Exact role name; default: all users.']],
            'additionalProperties' => false,
        ];
    }

    public function call(array $args): array
    {
        if ($bad = $this->unknownArgs($args, ['roleName'])) {
            return $this->error($bad);
        }
        $caller = $this->userHelper->getUser();
        if (!$caller instanceof \Mautic\UserBundle\Entity\User || !$caller->isAdmin()) {
            return $this->error('Only an admin can export users.');
        }

        try {
            return $this->ok($this->users->exportAll(is_string($args['roleName'] ?? null) ? $args['roleName'] : ''));
        } catch (AccessDefinitionException $e) {
            return $this->error($e->getMessage());
        }
    }
}
