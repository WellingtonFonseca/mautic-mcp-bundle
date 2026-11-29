<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\AccessPatches;

use Doctrine\ORM\EntityManagerInterface;
use Mautic\UserBundle\Entity\User;
use MauticPlugin\MauticPatchesBundle\Exception\AccessDefinitionException;
use MauticPlugin\MauticPatchesBundle\Service\Access\AccessGuard;
use MauticPlugin\MauticPatchesBundle\Service\Access\AccessUserDefinition;

/**
 * Shared by the user write tools (need the Patches plugin). They call the same service as the /api/access/users routes, so the
 * guards (admin only, no self delete/deactivate, no own admin removal, not the last active admin) and the audit entry are the API's.
 * dryRun is true unless the caller says false. No input or output carries a plain password; only an already-hashed passwordHash goes in.
 */
abstract class AbstractAccessUserWriteTool extends AbstractAccessWriteTool
{
    protected const DEFINITION_FIELDS = ['email', 'firstName', 'lastName', 'position', 'timezone', 'locale', 'signature', 'roleName', 'active', 'passwordHash'];

    public function __construct(protected AccessUserDefinition $users, protected EntityManagerInterface $em, protected AccessGuard $guard, protected \Mautic\CoreBundle\Helper\UserHelper $userHelper)
    {
    }

    /**
     * @param array<int, mixed> $definitions
     *
     * @return array<string, mixed>
     */
    protected function applyUsers(array $definitions, bool $dryRun, bool $sendReset, string $source): array
    {
        $caller = $this->userHelper->getUser();
        if (null !== ($refusal = $this->adminRefusal($this->guard, $caller))) {
            return $refusal;
        }
        try {
            return $this->ok($this->users->apply($definitions, $dryRun, $sendReset, $caller, $source));
        } catch (AccessDefinitionException $e) {
            return $this->error($e->getMessage());
        }
    }

    protected function findUser(string $username): ?User
    {
        $users = $this->em->getRepository(User::class)->findBy(['username' => trim($username)]);

        return 1 === count($users) ? $users[0] : null;
    }

    /**
     * @return string[] why the user cannot be deleted/deactivated (same rule as the route)
     */
    protected function removalBlockers(User $target, User $caller, string $verb): array
    {
        $admins = 0;
        foreach ($this->em->getRepository(User::class)->findBy(['isPublished' => true]) as $user) {
            $admins += $user->getRole() && $user->getRole()->isAdmin() ? 1 : 0;
        }
        $targetIsActiveAdmin = $target->isPublished() && $target->getRole() && $target->getRole()->isAdmin();

        return $this->guard->userRemovalBlockers((int) $target->getId() === (int) $caller->getId(), $verb, (bool) $targetIsActiveAdmin, $admins);
    }

    /**
     * @param array<string, mixed> $args
     *
     * @return array<string, mixed>
     */
    protected function actOnUser(array $args, string $action, bool $active = true): array
    {
        $dryRun = $this->dryRun($args);
        if (!is_string($args['username'] ?? null) || '' === trim($args['username']) || null === $dryRun) {
            return $this->error('"username" is required; dryRun must be a boolean.');
        }
        $caller = $this->userHelper->getUser();
        if (null !== ($refusal = $this->adminRefusal($this->guard, $caller))) {
            return $refusal;
        }
        if ('delete' === $action && ($args['confirmUsername'] ?? null) !== $args['username']) {
            return $this->error('"confirmUsername" must equal "username".');
        }
        $user = $this->findUser($args['username']);
        if (!$user instanceof User) {
            return $this->error(sprintf('No single user named "%s".', $args['username']));
        }
        $blocked = 'reset' === $action || ('active' === $action && $active) ? [] : $this->removalBlockers($user, $caller, 'delete' === $action ? 'deleted' : 'deactivated');
        $report  = ['dryRun' => $dryRun, 'username' => $user->getUsername(), 'applied' => false, 'blockedBy' => $blocked];
        if ($dryRun || [] !== $blocked) {
            return $this->ok($report);
        }
        try {
            return $this->ok(['dryRun' => false] + $this->users->act((int) $user->getId(), $action, $caller, $active));
        } catch (AccessDefinitionException $e) {
            return $this->error($e->getMessage());
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected static function userProperties(): array
    {
        return [
            'email'        => ['type' => 'string'],
            'firstName'    => ['type' => 'string'],
            'lastName'     => ['type' => 'string'],
            'position'     => ['type' => 'string'],
            'timezone'     => ['type' => 'string'],
            'locale'       => ['type' => 'string'],
            'signature'    => ['type' => 'string'],
            'roleName'     => ['type' => 'string', 'description' => 'Exact name of an existing role.'],
            'active'       => ['type' => 'boolean', 'default' => true],
            'passwordHash' => ['type' => 'string', 'description' => 'An already-hashed password (as in access_users_export), so the user keeps the same password. Never a plain password. Empty on an existing user keeps its password.'],
        ];
    }
}
