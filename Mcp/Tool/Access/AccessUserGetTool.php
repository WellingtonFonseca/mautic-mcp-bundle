<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Access;

use Doctrine\ORM\EntityManagerInterface;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\UserBundle\Entity\User;

class AccessUserGetTool extends AbstractAccessTool
{
    public function __construct(private EntityManagerInterface $em, private CorePermissions $permissions)
    {
    }

    public function name(): string
    {
        return 'access_user_get';
    }

    public function description(): string
    {
        return 'Get one user by "id" or exact "username": profile, active flag and role (id, name, isAdmin). Read-only: changes nothing; never returns the password, its hash, tokens or API keys. Needs user:users:view.';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'id'       => ['type' => 'integer', 'description' => 'User id.'],
                'username' => ['type' => 'string', 'description' => 'Exact username (used when id is not given).'],
            ],
            'additionalProperties' => false,
        ];
    }

    public function call(array $args): array
    {
        if (!$this->permissions->isGranted('user:users:view')) {
            return $this->error('You need user:users:view.');
        }
        if ($bad = $this->unknownArgs($args, ['id', 'username'])) {
            return $this->error($bad);
        }
        $repo = $this->em->getRepository(User::class);
        if (isset($args['id'])) {
            $user = is_int($args['id']) || (is_string($args['id']) && ctype_digit($args['id'])) ? $repo->find((int) $args['id']) : null;
        } elseif (isset($args['username']) && is_string($args['username']) && '' !== trim($args['username'])) {
            $user = $repo->findOneBy(['username' => trim($args['username'])]);
        } else {
            return $this->error('Provide "id" or "username".');
        }

        return $user instanceof User ? $this->ok(AccessFormat::user($user)) : $this->error('User not found.');
    }
}
