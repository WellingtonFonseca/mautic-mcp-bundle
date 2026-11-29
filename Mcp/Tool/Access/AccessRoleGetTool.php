<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Access;

use Doctrine\ORM\EntityManagerInterface;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\UserBundle\Entity\Role;

class AccessRoleGetTool extends AbstractAccessTool
{
    public function __construct(private EntityManagerInterface $em, private CorePermissions $permissions)
    {
    }

    public function name(): string
    {
        return 'access_role_get';
    }

    public function description(): string
    {
        return 'Get one role by "id" or by exact "name": id, name, description, isAdmin, number of users and its stored permission matrix (permissions: bundle:level => names). Read-only: changes nothing. Needs user:roles:view. An admin role has an empty matrix (it can do everything).';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'id'   => ['type' => 'integer', 'description' => 'Role id.'],
                'name' => ['type' => 'string', 'description' => 'Exact role name (used when id is not given).'],
            ],
            'additionalProperties' => false,
        ];
    }

    public function call(array $args): array
    {
        if (!$this->permissions->isGranted('user:roles:view')) {
            return $this->error('You need user:roles:view.');
        }
        if ($bad = $this->unknownArgs($args, ['id', 'name'])) {
            return $this->error($bad);
        }
        $repo = $this->em->getRepository(Role::class);
        if (isset($args['id'])) {
            $role = is_int($args['id']) || (is_string($args['id']) && ctype_digit($args['id'])) ? $repo->find((int) $args['id']) : null;
        } elseif (isset($args['name']) && is_string($args['name']) && '' !== trim($args['name'])) {
            $found = $repo->findBy(['name' => trim($args['name'])]);
            if (count($found) > 1) {
                return $this->error(sprintf('Two roles are named "%s": use "id".', $args['name']));
            }
            $role = $found[0] ?? null;
        } else {
            return $this->error('Provide "id" or "name".');
        }
        if (!$role instanceof Role) {
            return $this->error('Role not found.');
        }

        $users = (int) $this->em->createQuery('SELECT COUNT(u.id) FROM '.\Mautic\UserBundle\Entity\User::class.' u WHERE u.role = :r')->setParameter('r', $role)->getSingleScalarResult();

        return $this->ok(AccessFormat::role($role) + [
            'userCount'   => $users,
            'permissions' => (object) ($role->isAdmin() ? [] : (array) $role->getRawPermissions()),
        ]);
    }
}
