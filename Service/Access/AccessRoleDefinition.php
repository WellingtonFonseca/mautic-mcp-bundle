<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Service\Access;

use Doctrine\ORM\EntityManagerInterface;
use Mautic\CoreBundle\Model\AuditLogModel;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\UserBundle\Entity\Role;
use Mautic\UserBundle\Entity\User;
use Mautic\UserBundle\Model\RoleModel;
use MauticPlugin\MauticMcpBundle\Exception\AccessDefinitionException;

/**
 * Roles as a portable definition (format mautic.access.role.v1: the name is the key, no id, permissions normalized) and the apply of a
 * definition on this instance: match by name, create or update, report what changes. Core stores a "bundle:level" this instance does not
 * know without complaint, so the keys are checked against the catalog first: an unknown one is not stored and is listed.
 */
class AccessRoleDefinition
{
    public const FORMAT       = 'mautic.access.role.v1';
    public const FORMAT_LIST  = 'mautic.access.roles.v1';
    public const MODE_REPLACE = 'replace';
    public const MODE_MERGE   = 'merge';

    public function __construct(
        private EntityManagerInterface $em,
        private RoleModel $roleModel,
        private CorePermissions $security,
        private AuditLogModel $auditLog,
        private AccessGuard $guard
    ) {
    }

    /**
     * @return array<string, string[]> "bundle:level" => the names this instance accepts
     */
    public function catalog(): array
    {
        $catalog = [];
        foreach ($this->security->getPermissionObjects() as $bundle => $object) {
            if (!$object->isEnabled()) {
                continue;
            }
            foreach ($object->getPermissions() as $level => $names) {
                $values = array_map('strval', array_keys((array) $names));
                sort($values);
                $catalog[$bundle.':'.$level] = $values;
            }
        }
        ksort($catalog);

        return $catalog;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws AccessDefinitionException no such role, or two roles with this name
     */
    public function export(string $name): array
    {
        $roles = $this->em->getRepository(Role::class)->findBy(['name' => trim($name)]);
        if ([] === $roles) {
            throw new AccessDefinitionException(sprintf('No role named "%s".', $name), 404);
        }
        if (count($roles) > 1) {
            throw new AccessDefinitionException(sprintf('Two roles are named "%s": rename one first.', $name), 409);
        }

        return $this->definition($roles[0]);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws AccessDefinitionException two roles with the same name
     */
    public function exportAll(string $source = ''): array
    {
        $roles = $this->em->getRepository(Role::class)->findBy([], ['name' => 'ASC']);
        $names = array_count_values(array_map(static fn (Role $role): string => mb_strtolower((string) $role->getName()), $roles));
        $dups  = array_keys(array_filter($names, static fn (int $count): bool => $count > 1));
        if ([] !== $dups) {
            throw new AccessDefinitionException('Roles with the same name, rename them first: '.implode(', ', $dups), 409);
        }

        return [
            'format'     => self::FORMAT_LIST,
            'source'     => $source,
            'exportedAt' => gmdate('c'),
            'roles'      => array_map(fn (Role $role): array => $this->definition($role), $roles),
        ];
    }

    /**
     * @param array<int, mixed> $definitions
     *
     * @return array<string, mixed> the report; nothing is saved while $dryRun, nor when a guard blocks or strict finds an unknown key
     *
     * @throws AccessDefinitionException a definition of the wrong shape
     */
    public function apply(array $definitions, string $mode, bool $dryRun, bool $strict, User $caller, string $source = ''): array
    {
        if (!in_array($mode, [self::MODE_REPLACE, self::MODE_MERGE], true)) {
            throw new AccessDefinitionException('mode must be "replace" or "merge".', 400);
        }
        $refusal = $this->guard->writeRefusal((bool) $caller->isAdmin());
        if (null !== $refusal) {
            throw new AccessDefinitionException($refusal, 403);
        }

        $catalog = $this->catalog();
        $plans   = [];
        $seen    = [];
        foreach ($definitions as $definition) {
            $plan = $this->plan($this->normalize($definition), $mode, $catalog);
            $key = mb_strtolower($plan['name']);
            if (isset($seen[$key])) {
                throw new AccessDefinitionException(sprintf('Role "%s" is twice in the request.', $plan['name']), 400);
            }
            $seen[$key]          = true;
            $plans[]             = $plan;
        }

        $blockedBy = $this->blockers($plans, $caller);
        $unknown   = array_merge([], ...array_map(static fn (array $plan): array => $plan['report']['unknownPermissions'], $plans));
        $reports   = array_map(static fn (array $plan): array => $plan['report'], $plans);
        $refused   = [] !== $blockedBy || ($strict && [] !== $unknown);

        $summary = [
            'dryRun'    => $dryRun,
            'mode'      => $mode,
            'applied'   => false,
            'blockedBy' => $blockedBy,
            'roles'     => $reports,
        ];
        if ($refused || $dryRun) {
            return $this->asObjects($summary);
        }

        $connection = $this->em->getConnection();
        $connection->beginTransaction();
        try {
            foreach ($plans as $plan) {
                if ($plan['report']['changed']) {
                    $this->save($plan);
                }
            }
            $summary['applied'] = true;
            $this->audit($summary, $source);
            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();

            throw $e;
        }

        return $this->asObjects($summary);
    }

    /**
     * The maps of a report are objects in the JSON even when empty ({} and not []).
     *
     * @param array<string, mixed> $summary
     *
     * @return array<string, mixed>
     */
    private function asObjects(array $summary): array
    {
        foreach ($summary['roles'] as &$report) {
            $report['added']   = (object) $report['added'];
            $report['removed'] = (object) $report['removed'];
        }

        return $summary;
    }

    /**
     * @return array<string, mixed>
     */
    private function definition(Role $role): array
    {
        return [
            'format'      => self::FORMAT,
            'name'        => (string) $role->getName(),
            'description' => (string) $role->getDescription(),
            'isAdmin'     => $role->isAdmin(),
            'permissions' => (object) ($role->isAdmin() ? [] : $this->normalizePermissions((array) $role->getRawPermissions())),
        ];
    }

    /**
     * @return array{name: string, description: string, isAdmin: bool, permissions: array<string, string[]>}
     */
    private function normalize(mixed $definition): array
    {
        if (!is_array($definition) || !is_string($definition['name'] ?? null) || '' === trim($definition['name'])) {
            throw new AccessDefinitionException('Each definition needs a name.', 400);
        }
        if (isset($definition['format']) && self::FORMAT !== $definition['format']) {
            throw new AccessDefinitionException(sprintf('Unknown format "%s", expected %s.', is_scalar($definition['format']) ? $definition['format'] : '?', self::FORMAT), 400);
        }
        $permissions = $definition['permissions'] ?? [];
        if (!is_array($permissions) || !is_bool($definition['isAdmin'] ?? false)) {
            throw new AccessDefinitionException(sprintf('Role "%s": permissions must be an object and isAdmin a boolean.', $definition['name']), 400);
        }
        $isAdmin = (bool) ($definition['isAdmin'] ?? false);

        return [
            'name'        => trim($definition['name']),
            'description' => (string) ($definition['description'] ?? ''),
            'isAdmin'     => $isAdmin,
            'permissions' => $isAdmin ? [] : $this->normalizePermissions($permissions),
        ];
    }

    /**
     * @param array<mixed> $permissions
     *
     * @return array<string, string[]> sorted, empty entries dropped
     */
    private function normalizePermissions(array $permissions): array
    {
        $normalized = [];
        foreach ($permissions as $key => $names) {
            $names = array_values(array_unique(array_map('strval', array_filter((array) $names, 'is_scalar'))));
            sort($names);
            if ([] !== $names) {
                $normalized[(string) $key] = $names;
            }
        }
        ksort($normalized);

        return $normalized;
    }

    /**
     * @param array{name: string, description: string, isAdmin: bool, permissions: array<string, string[]>} $definition
     * @param array<string, string[]>                                                                       $catalog
     *
     * @return array<string, mixed>
     */
    private function plan(array $definition, string $mode, array $catalog): array
    {
        $roles = $this->em->getRepository(Role::class)->findBy(['name' => $definition['name']]);
        if (count($roles) > 1) {
            throw new AccessDefinitionException(sprintf('Two roles are named "%s" here: rename one first.', $definition['name']), 409);
        }
        $role = $roles[0] ?? null;

        $unknown = [];
        $known   = [];
        foreach ($definition['permissions'] as $key => $names) {
            foreach ($names as $name) {
                if (in_array($name, $catalog[$key] ?? [], true)) {
                    $known[$key][] = $name;
                } else {
                    $unknown[] = $key.':'.$name;
                }
            }
        }

        $current = null === $role || $role->isAdmin() ? [] : $this->normalizePermissions((array) $role->getRawPermissions());
        $target  = $definition['isAdmin'] ? [] : (self::MODE_MERGE === $mode ? $this->normalizePermissions(array_merge_recursive($current, $known)) : $this->normalizePermissions($known));
        // merge never takes isAdmin away; an admin role keeps its (empty) matrix
        $isAdmin = self::MODE_MERGE === $mode && null !== $role && $role->isAdmin() ? true : $definition['isAdmin'];
        if ($isAdmin) {
            $target = [];
        }
        $added   = $this->difference($target, $current);
        $removed = $this->difference($current, $target);
        $created = null === $role;
        $adminChange = $created ? $isAdmin : $isAdmin !== $role->isAdmin();
        $descriptionChange = !$created && self::MODE_REPLACE === $mode && $definition['description'] !== (string) $role->getDescription();
        $changed = $created || [] !== $added || [] !== $removed || $adminChange || $descriptionChange;

        return [
            'name'        => $definition['name'],
            'description' => $created || self::MODE_REPLACE === $mode ? $definition['description'] : (string) $role->getDescription(),
            'isAdmin'     => $isAdmin,
            'permissions' => $target,
            'role'        => $role,
            'report'      => [
                'name'               => $definition['name'],
                'created'            => $created,
                'changed'            => $changed,
                'isAdminChange'      => $adminChange,
                'added'              => $added,
                'removed'            => $removed,
                'unknownPermissions' => $unknown,
                'usersAffected'      => $created || !$changed ? 0 : $this->countUsers($role),
            ],
        ];
    }

    /**
     * @param array<string, string[]> $from
     * @param array<string, string[]> $without
     *
     * @return array<string, string[]> what $from has that $without has not
     */
    private function difference(array $from, array $without): array
    {
        $diff = [];
        foreach ($from as $key => $names) {
            $rest = array_values(array_diff($names, $without[$key] ?? []));
            if ([] !== $rest) {
                $diff[$key] = $rest;
            }
        }

        return $diff;
    }

    private function countUsers(Role $role): int
    {
        return (int) $this->em->getRepository(User::class)->count(['role' => $role]);
    }

    /**
     * @param array<int, array<string, mixed>> $plans
     *
     * @return string[]
     */
    private function blockers(array $plans, User $caller): array
    {
        $finalAdmin = [];
        foreach ($plans as $plan) {
            if (null !== $plan['role']) {
                $finalAdmin[(int) $plan['role']->getId()] = $plan['isAdmin'];
            }
        }
        $before = 0;
        $after  = 0;
        foreach ($this->em->getRepository(User::class)->findBy(['isPublished' => true]) as $user) {
            $role = $user->getRole();
            if (null === $role) {
                continue;
            }
            $before += $role->isAdmin() ? 1 : 0;
            $after  += ($finalAdmin[(int) $role->getId()] ?? $role->isAdmin()) ? 1 : 0;
        }
        $callerRoleId = $caller->getRole() ? (int) $caller->getRole()->getId() : 0;
        $callerStays  = $finalAdmin[$callerRoleId] ?? true;

        return $this->guard->adminRoleBlockers((bool) $caller->isAdmin(), $callerStays, $before, $after);
    }

    /**
     * @param array<string, mixed> $plan
     */
    private function save(array $plan): void
    {
        $role = $plan['role'] ?? new Role();
        $role->setName($plan['name']);
        $role->setDescription($plan['description']);
        $role->setIsAdmin($plan['isAdmin']);
        $this->roleModel->setRolePermissions($role, $plan['permissions']);
        $this->roleModel->saveEntity($role);
    }

    /**
     * @param array<string, mixed> $summary
     */
    private function audit(array $summary, string $source): void
    {
        $details = ['mode' => $summary['mode'], 'source' => $source];
        foreach ($summary['roles'] as $report) {
            if ($report['changed']) {
                $details['roles'][$report['name']] = [
                    'created' => $report['created'],
                    'added'   => array_sum(array_map('count', $report['added'])),
                    'removed' => array_sum(array_map('count', $report['removed'])),
                    'users'   => $report['usersAffected'],
                ];
            }
        }
        $this->auditLog->writeToLog([
            'bundle'    => 'user',
            'object'    => 'access',
            'objectId'  => 0,
            'action'    => 'apply',
            'details'   => $details,
            'ipAddress' => '',
        ]);
    }
}
