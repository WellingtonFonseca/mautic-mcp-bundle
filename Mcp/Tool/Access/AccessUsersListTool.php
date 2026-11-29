<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Access;

use Doctrine\ORM\EntityManagerInterface;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\UserBundle\Entity\User;

class AccessUsersListTool extends AbstractAccessTool
{
    private const DEFAULT_LIMIT = 50;
    private const MAX_LIMIT     = 200;

    public function __construct(private EntityManagerInterface $em, private CorePermissions $permissions)
    {
    }

    public function name(): string
    {
        return 'access_users_list';
    }

    public function description(): string
    {
        return 'List Mautic users (id, username, e-mail, names, active, role), ordered by username. Filters: "search" (part of username, e-mail or name), "roleName" (exact role name), "active" (true/false). Read-only: changes nothing; never returns passwords or hashes. Needs user:users:view.';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'search'   => ['type' => 'string', 'description' => 'Part of username, e-mail, first or last name.'],
                'roleName' => ['type' => 'string', 'description' => 'Exact role name.'],
                'active'   => ['type' => 'boolean', 'description' => 'true = only active users, false = only inactive.'],
                'limit'    => ['type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_LIMIT, 'default' => self::DEFAULT_LIMIT],
            ],
            'additionalProperties' => false,
        ];
    }

    public function call(array $args): array
    {
        if (!$this->permissions->isGranted('user:users:view')) {
            return $this->error('You need user:users:view.');
        }
        if ($bad = $this->unknownArgs($args, ['search', 'roleName', 'active', 'limit'])) {
            return $this->error($bad);
        }
        if (isset($args['active']) && !is_bool($args['active'])) {
            return $this->error('"active" must be a boolean.');
        }
        if (isset($args['limit']) && !is_int($args['limit'])) {
            return $this->error('"limit" must be an integer.');
        }
        $limit = max(1, min(self::MAX_LIMIT, (int) ($args['limit'] ?? self::DEFAULT_LIMIT)));

        $qb = $this->em->getRepository(User::class)->createQueryBuilder('u')->leftJoin('u.role', 'r')->orderBy('u.username', 'ASC');
        $search = isset($args['search']) && is_string($args['search']) ? trim($args['search']) : '';
        if ('' !== $search) {
            $qb->andWhere('u.username LIKE :s OR u.email LIKE :s OR u.firstName LIKE :s OR u.lastName LIKE :s')->setParameter('s', '%'.addcslashes($search, '%_\\').'%');
        }
        if (isset($args['roleName']) && is_string($args['roleName']) && '' !== trim($args['roleName'])) {
            $qb->andWhere('r.name = :rn')->setParameter('rn', trim($args['roleName']));
        }
        if (isset($args['active'])) {
            $qb->andWhere('u.isPublished = :a')->setParameter('a', $args['active']);
        }

        $total = (int) (clone $qb)->select('COUNT(u.id)')->resetDQLPart('orderBy')->getQuery()->getSingleScalarResult();
        $users = array_map(static fn (User $u): array => AccessFormat::user($u), $qb->setMaxResults($limit)->getQuery()->getResult());

        return $this->ok(['total' => $total, 'count' => count($users), 'users' => $users]);
    }
}
