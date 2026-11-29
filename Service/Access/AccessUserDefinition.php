<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Service\Access;

use Doctrine\ORM\EntityManagerInterface;
use Mautic\CoreBundle\Model\AuditLogModel;
use Mautic\UserBundle\Entity\Role;
use Mautic\UserBundle\Entity\User;
use Mautic\UserBundle\Model\UserModel;
use MauticPlugin\MauticMcpBundle\Exception\AccessDefinitionException;

/**
 * Users as a portable definition (format mautic.access.user.v1: the username is the key, no id) and the apply on this instance: match by
 * username, create or update, role by name. The password goes as the hash, as is, so one person logs in to every instance with one
 * password. Never exported or applied: plain password, reset tokens, API keys, lastLogin, lastActive, preferences. Users are never deleted
 * by an apply.
 */
class AccessUserDefinition
{
    public const FORMAT      = 'mautic.access.user.v1';
    public const FORMAT_LIST = 'mautic.access.users.v1';

    private const FIELDS = ['email', 'firstName', 'lastName', 'position', 'timezone', 'locale', 'signature'];

    public function __construct(
        private EntityManagerInterface $em,
        private UserModel $userModel,
        private AuditLogModel $auditLog,
        private AccessGuard $guard
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function exportAll(string $roleName, string $source = ''): array
    {
        $criteria = [];
        if ('' !== trim($roleName)) {
            $roles = $this->em->getRepository(Role::class)->findBy(['name' => trim($roleName)]);
            if ([] === $roles) {
                throw new AccessDefinitionException(sprintf('No role named "%s".', $roleName), 404);
            }
            $criteria['role'] = $roles;
        }
        $users = $this->em->getRepository(User::class)->findBy($criteria, ['username' => 'ASC']);

        return [
            'format'     => self::FORMAT_LIST,
            'source'     => $source,
            'exportedAt' => gmdate('c'),
            'users'      => array_map(fn (User $user): array => $this->definition($user), $users),
        ];
    }

    /**
     * @param array<int, mixed> $definitions
     *
     * @return array<string, mixed> the report; nothing is saved while $dryRun or when a guard blocks
     */
    public function apply(array $definitions, bool $dryRun, bool $sendReset, User $caller, string $source = ''): array
    {
        $refusal = $this->guard->writeRefusal((bool) $caller->isAdmin());
        if (null !== $refusal) {
            throw new AccessDefinitionException(str_replace('roles', 'users', $refusal), 403);
        }

        $plans = [];
        $seen   = [];
        $emails = [];
        foreach ($definitions as $definition) {
            $plan = $this->plan($this->normalize($definition));
            $key  = mb_strtolower($plan['username']);
            if (isset($seen[$key])) {
                throw new AccessDefinitionException(sprintf('User "%s" is twice in the request.', $plan['username']), 400);
            }
            $seen[$key] = true;
            $email      = mb_strtolower($plan['definition']['email']);
            if ('' !== $email) {
                if (isset($emails[$email])) {
                    $plan['report']['skipped']       = true;
                    $plan['report']['skipReasons'][] = sprintf('email "%s" is used twice in the request', $plan['definition']['email']);
                }
                $emails[$email] = true;
            }
            $plans[] = $plan;
        }

        $blockedBy = $this->blockers($plans, $caller);
        $summary   = [
            'dryRun'       => $dryRun,
            'applied'      => false,
            'blockedBy'    => $blockedBy,
            'users'        => array_map(static fn (array $plan): array => $plan['report'], $plans),
            'onlyOnTarget' => $this->onlyOnTarget($seen),
        ];
        if ([] !== $blockedBy || $dryRun) {
            return $summary;
        }

        $connection = $this->em->getConnection();
        $connection->beginTransaction();
        try {
            foreach ($plans as &$plan) {
                if ($plan['report']['changed'] && !$plan['report']['skipped']) {
                    $plan['user'] = $this->save($plan);
                }
            }
            unset($plan);
            $summary['applied'] = true;
            $this->audit($summary, $source);
            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();

            throw $e;
        }

        if ($sendReset) {
            foreach ($plans as $plan) {
                if ($plan['report']['created'] && !$plan['report']['skipped'] && $plan['user'] instanceof User) {
                    $this->userModel->sendResetEmail($plan['user']);
                }
            }
        }

        return $summary;
    }

    /**
     * Delete, (de)activate or reset one user. The guards run for the caller; nothing is changed when one blocks.
     *
     * @return array<string, mixed>
     */
    public function act(int $id, string $action, User $caller, bool $active = true): array
    {
        $refusal = $this->guard->writeRefusal((bool) $caller->isAdmin());
        if (null !== $refusal) {
            throw new AccessDefinitionException(str_replace('roles', 'users', $refusal), 403);
        }
        $user = $this->em->getRepository(User::class)->find($id);
        if (!$user instanceof User) {
            throw new AccessDefinitionException(sprintf('No user with id %d.', $id), 404);
        }

        $blockers = [];
        if ('reset' !== $action && ('delete' === $action || !$active)) {
            $blockers = $this->guard->userRemovalBlockers((int) $user->getId() === (int) $caller->getId(), 'delete' === $action ? 'deleted' : 'deactivated', $this->isActiveAdmin($user), $this->activeAdmins());
        }
        if ([] !== $blockers) {
            return ['applied' => false, 'blockedBy' => $blockers, 'username' => (string) $user->getUsername()];
        }

        $username = (string) $user->getUsername();
        if ('delete' === $action) {
            $this->userModel->deleteEntity($user);
        } elseif ('reset' === $action) {
            $this->userModel->sendResetEmail($user);
        } else {
            $user->setIsPublished($active);
            $this->userModel->saveEntity($user);
        }
        $this->auditLog->writeToLog([
            'bundle'    => 'user',
            'object'    => 'access',
            'objectId'  => 0,
            'action'    => 'user-'.$action,
            'details'   => ['username' => $username, 'active' => $active],
            'ipAddress' => '',
        ]);

        return ['applied' => true, 'blockedBy' => [], 'username' => $username];
    }

    /**
     * @return array<string, mixed>
     */
    private function definition(User $user): array
    {
        return [
            'format'       => self::FORMAT,
            'username'     => (string) $user->getUsername(),
            'email'        => (string) $user->getEmail(),
            'firstName'    => (string) $user->getFirstName(),
            'lastName'     => (string) $user->getLastName(),
            'position'     => (string) $user->getPosition(),
            'timezone'     => (string) $user->getTimezone(),
            'locale'       => (string) $user->getLocale(),
            'signature'    => (string) $user->getSignature(),
            'roleName'     => $user->getRole() ? (string) $user->getRole()->getName() : '',
            'active'       => (bool) $user->isPublished(),
            'passwordHash' => (string) $user->getPassword(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function normalize(mixed $definition): array
    {
        if (!is_array($definition) || !is_string($definition['username'] ?? null) || '' === trim($definition['username'])) {
            throw new AccessDefinitionException('Each definition needs a username.', 400);
        }
        if (isset($definition['format']) && self::FORMAT !== $definition['format']) {
            throw new AccessDefinitionException(sprintf('Unknown format "%s", expected %s.', is_scalar($definition['format']) ? $definition['format'] : '?', self::FORMAT), 400);
        }
        if (!is_bool($definition['active'] ?? true)) {
            throw new AccessDefinitionException(sprintf('User "%s": active must be a boolean.', $definition['username']), 400);
        }
        $normalized = ['username' => trim($definition['username'])];
        foreach (self::FIELDS as $field) {
            $normalized[$field] = isset($definition[$field]) && is_scalar($definition[$field]) ? (string) $definition[$field] : '';
        }
        $normalized['roleName']     = is_string($definition['roleName'] ?? null) ? trim($definition['roleName']) : '';
        $normalized['active']       = (bool) ($definition['active'] ?? true);
        $normalized['passwordHash'] = is_string($definition['passwordHash'] ?? null) ? $definition['passwordHash'] : '';

        return $normalized;
    }

    /**
     * @param array<string, mixed> $definition
     *
     * @return array<string, mixed>
     */
    private function plan(array $definition): array
    {
        $users = $this->em->getRepository(User::class)->findBy(['username' => $definition['username']]);
        if (count($users) > 1) {
            throw new AccessDefinitionException(sprintf('Two users are named "%s" here.', $definition['username']), 409);
        }
        $user    = $users[0] ?? null;
        $created = null === $user;

        $skip  = [];
        $roles = '' === $definition['roleName'] ? [] : $this->em->getRepository(Role::class)->findBy(['name' => $definition['roleName']]);
        $role  = $roles[0] ?? null;
        if ('' === $definition['roleName'] || [] === $roles) {
            $skip[] = sprintf('role "%s" does not exist here', $definition['roleName']);
        } elseif (count($roles) > 1) {
            $skip[] = sprintf('two roles are named "%s" here', $definition['roleName']);
        }
        $hash = $definition['passwordHash'];
        if ('' !== $hash && null === password_get_info($hash)['algo']) {
            $skip[] = 'passwordHash is not a hash this instance can verify (no known algorithm)';
        }
        if ($created && '' === $hash) {
            $skip[] = 'passwordHash is missing: a new user needs it';
        }
        if ($created && '' === $definition['email']) {
            $skip[] = 'email is missing: a new user needs it';
        }

        if ('' !== $definition['email']) {
            foreach ($this->em->getRepository(User::class)->findBy(['email' => $definition['email']]) as $other) {
                if ($other !== $user) {
                    $skip[] = sprintf('email "%s" belongs to another user here', $definition['email']);
                    break;
                }
            }
        }

        $changes = [];
        if ($created) {
            $changes = ['username'];
        } else {
            foreach (self::FIELDS as $field) {
                if ($definition[$field] !== (string) $user->{'get'.ucfirst($field)}()) {
                    $changes[] = $field;
                }
            }
            if ($role instanceof Role && (int) $user->getRole()?->getId() !== (int) $role->getId()) {
                $changes[] = 'role';
            }
            if ($definition['active'] !== (bool) $user->isPublished()) {
                $changes[] = 'active';
            }
            if ('' !== $hash && $hash !== (string) $user->getPassword()) {
                $changes[] = 'password';
            }
        }

        return [
            'username'   => $definition['username'],
            'definition' => $definition,
            'user'       => $user,
            'role'       => $role,
            'report'     => [
                'username' => $definition['username'],
                'created'  => $created,
                'changed'  => [] !== $changes,
                'changes'  => $changes,
                'skipped'  => [] !== $skip,
                'skipReasons' => $skip,
            ],
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $plans
     *
     * @return string[]
     */
    private function blockers(array $plans, User $caller): array
    {
        $blockers = [];
        $before   = $this->activeAdmins();
        $after    = $before;
        foreach ($plans as $plan) {
            $user = $plan['user'];
            if ($plan['report']['skipped'] || !$plan['report']['changed']) {
                continue;
            }
            if (!$user instanceof User) {
                $after += ($plan['definition']['active'] && $plan['role'] instanceof Role && $plan['role']->isAdmin()) ? 1 : 0;

                continue;
            }
            $def         = $plan['definition'];
            $wasAdmin    = $this->isActiveAdmin($user);
            $willBeAdmin = $def['active'] && $plan['role'] instanceof Role && $plan['role']->isAdmin();
            $after += ($willBeAdmin ? 1 : 0) - ($wasAdmin ? 1 : 0);
            if ((int) $user->getId() === (int) $caller->getId() && ($wasAdmin && !$willBeAdmin)) {
                $blockers[] = 'Cannot deactivate yourself or remove your own admin role.';
            }
        }
        if ($before > 0 && $after <= 0) {
            $blockers[] = 'Would leave no active admin user.';
        }

        return array_values(array_unique($blockers));
    }

    /**
     * @param array<string, bool> $seen usernames of the request, lowercase
     *
     * @return string[]
     */
    private function onlyOnTarget(array $seen): array
    {
        $names = [];
        foreach ($this->em->getRepository(User::class)->findBy([], ['username' => 'ASC']) as $user) {
            if (!isset($seen[mb_strtolower((string) $user->getUsername())])) {
                $names[] = (string) $user->getUsername();
            }
        }

        return $names;
    }

    private function isActiveAdmin(User $user): bool
    {
        return $user->isPublished() && null !== $user->getRole() && $user->getRole()->isAdmin();
    }

    private function activeAdmins(): int
    {
        $count = 0;
        foreach ($this->em->getRepository(User::class)->findBy(['isPublished' => true]) as $user) {
            $count += $this->isActiveAdmin($user) ? 1 : 0;
        }

        return $count;
    }

    /**
     * @param array<string, mixed> $plan
     */
    private function save(array $plan): User
    {
        $def  = $plan['definition'];
        $user = $plan['user'] ?? new User();
        $user->setUsername($def['username']);
        $user->setEmail($def['email']);
        $user->setFirstName($def['firstName']);
        $user->setLastName($def['lastName']);
        $user->setPosition($def['position']);
        $user->setTimezone($def['timezone']);
        $user->setLocale('' === $def['locale'] ? null : $def['locale']);
        $user->setSignature($def['signature']);
        $user->setRole($plan['role']);
        $user->setIsPublished($def['active']);
        if ('' !== $def['passwordHash']) {
            // the hash as is: no plain password goes through the hasher
            $user->setPassword($def['passwordHash']);
        }
        $this->userModel->saveEntity($user);

        return $user;
    }

    /**
     * @param array<string, mixed> $summary
     */
    private function audit(array $summary, string $source): void
    {
        $details = ['source' => $source, 'created' => [], 'updated' => []];
        foreach ($summary['users'] as $report) {
            if ($report['changed'] && !$report['skipped']) {
                $details[$report['created'] ? 'created' : 'updated'][] = $report['username'];
            }
        }
        $this->auditLog->writeToLog([
            'bundle'    => 'user',
            'object'    => 'access',
            'objectId'  => 0,
            'action'    => 'apply-users',
            'details'   => $details,
            'ipAddress' => '',
        ]);
    }
}
