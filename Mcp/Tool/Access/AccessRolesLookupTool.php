<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Access;

use Doctrine\ORM\EntityManagerInterface;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\UserBundle\Entity\Role;

class AccessRolesLookupTool extends AbstractAccessTool
{
    public function __construct(private EntityManagerInterface $em, private CorePermissions $permissions)
    {
    }

    public function name(): string
    {
        return 'access_roles_lookup';
    }

    public function description(): string
    {
        return 'Short list of roles (id and name only) to pick a role, like the role select of the user form (GET /api/users/list/roles). Read-only: changes nothing. Needs user:users:create or user:users:edit (same gate as the endpoint).';
    }

    public function inputSchema(): array
    {
        return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
    }

    public function call(array $args): array
    {
        if (!$this->permissions->isGranted(['user:users:create', 'user:users:edit'], 'MATCH_ONE')) {
            return $this->error('You need user:users:create or user:users:edit.');
        }
        if ($bad = $this->unknownArgs($args, [])) {
            return $this->error($bad);
        }
        $roles = array_map(
            static fn (Role $r): array => ['id' => (int) $r->getId(), 'name' => (string) $r->getName()],
            $this->em->getRepository(Role::class)->findBy([], ['name' => 'ASC'])
        );

        return $this->ok(['count' => count($roles), 'roles' => $roles]);
    }
}
