<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Access;

use Doctrine\ORM\EntityManagerInterface;
use Mautic\CoreBundle\Helper\UserHelper;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\UserBundle\Entity\User;

class AccessUserCheckPermissionTool extends AbstractAccessTool
{
    public function __construct(private EntityManagerInterface $em, private CorePermissions $permissions, private UserHelper $userHelper)
    {
    }

    public function name(): string
    {
        return 'access_user_check_permission';
    }

    public function description(): string
    {
        return 'Check whether a user holds each of the given permissions (like POST /api/users/{id}/permissioncheck). "permissions" is a list of "bundle:level:name" strings, e.g. "lead:leads:viewown". "userId" defaults to the authenticated user; checking another user needs user:users:view. Read-only: changes nothing. Returns {permission: true|false}.';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'permissions' => ['type' => 'array', 'items' => ['type' => 'string'], 'minItems' => 1, 'description' => 'Permission names, e.g. ["lead:leads:viewown", "user:roles:view"].'],
                'userId'      => ['type' => 'integer', 'description' => 'User to check. Default: the authenticated user.'],
            ],
            'required'             => ['permissions'],
            'additionalProperties' => false,
        ];
    }

    public function call(array $args): array
    {
        if ($bad = $this->unknownArgs($args, ['permissions', 'userId'])) {
            return $this->error($bad);
        }
        $list = $args['permissions'] ?? null;
        if (!is_array($list) || [] === $list || array_filter($list, static fn ($p): bool => !is_string($p) || '' === trim($p))) {
            return $this->error('"permissions" must be a non-empty list of strings.');
        }
        $list = array_values(array_unique(array_map('trim', $list)));

        $self = $this->userHelper->getUser();
        if (isset($args['userId']) && (!is_int($args['userId']) || !($self instanceof User && $self->getId() === $args['userId']))) {
            if (!is_int($args['userId'])) {
                return $this->error('"userId" must be an integer.');
            }
            if (!$this->permissions->isGranted('user:users:view')) {
                return $this->error('You need user:users:view to check another user.');
            }
            $user = $this->em->getRepository(User::class)->find($args['userId']);
        } else {
            $user = $self;
        }
        if (!$user instanceof User) {
            return $this->error('User not found.');
        }

        $result = $this->permissions->isGranted($list, 'RETURN_ARRAY', $user, true);

        return $this->ok(['userId' => (int) $user->getId(), 'permissions' => (object) array_map('boolval', (array) $result)]);
    }
}
