<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Access;

use Doctrine\ORM\EntityManagerInterface;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\UserBundle\Entity\Role;

class AccessRolesListTool extends AbstractAccessTool
{
    public function __construct(private EntityManagerInterface $em, private CorePermissions $permissions)
    {
    }

    public function name(): string
    {
        return 'access_roles_list';
    }

    public function description(): string
    {
        return 'List the roles of this Mautic (id, name, description, isAdmin), ordered by name. Optional "search" filters by part of the name. Read-only: changes nothing. Needs user:roles:view. Does not return the permission matrix: use access_role_get for one role.';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => ['search' => ['type' => 'string', 'description' => 'Part of the role name.']],
            'additionalProperties' => false,
        ];
    }

    public function call(array $args): array
    {
        if (!$this->permissions->isGranted('user:roles:view')) {
            return $this->error('You need user:roles:view.');
        }
        if ($bad = $this->unknownArgs($args, ['search'])) {
            return $this->error($bad);
        }
        $search = isset($args['search']) && is_string($args['search']) ? trim($args['search']) : '';

        $qb = $this->em->getRepository(Role::class)->createQueryBuilder('r')->orderBy('r.name', 'ASC');
        if ('' !== $search) {
            $qb->andWhere('r.name LIKE :s')->setParameter('s', '%'.addcslashes($search, '%_\\').'%');
        }
        $roles = array_map(static fn (Role $r): array => AccessFormat::role($r), $qb->getQuery()->getResult());

        return $this->ok(['count' => count($roles), 'roles' => $roles]);
    }
}
