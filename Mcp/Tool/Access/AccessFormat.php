<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Access;

use Mautic\UserBundle\Entity\Role;
use Mautic\UserBundle\Entity\User;

/**
 * Output shapes of roles and users. Never contains a password, a hash, a token or an API key.
 */
final class AccessFormat
{
    /**
     * @return array<string, mixed>
     */
    public static function role(Role $role): array
    {
        return [
            'id'          => (int) $role->getId(),
            'name'        => (string) $role->getName(),
            'description' => (string) $role->getDescription(),
            'isAdmin'     => (bool) $role->isAdmin(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function user(User $user): array
    {
        $role = $user->getRole();

        return [
            'id'        => (int) $user->getId(),
            'username'  => (string) $user->getUsername(),
            'email'     => (string) $user->getEmail(),
            'firstName' => (string) $user->getFirstName(),
            'lastName'  => (string) $user->getLastName(),
            'position'  => (string) $user->getPosition(),
            'timezone'  => (string) $user->getTimezone(),
            'locale'    => (string) $user->getLocale(),
            'active'    => (bool) $user->isPublished(),
            'role'      => $role instanceof Role ? ['id' => (int) $role->getId(), 'name' => (string) $role->getName(), 'isAdmin' => (bool) $role->isAdmin()] : null,
        ];
    }
}
