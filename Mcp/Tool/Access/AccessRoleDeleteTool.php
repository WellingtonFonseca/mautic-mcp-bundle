<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Access;

use Doctrine\ORM\EntityManagerInterface;
use Mautic\ApiBundle\Entity\oAuth2\Client;
use Mautic\CoreBundle\Helper\UserHelper;
use Mautic\UserBundle\Entity\Role;
use Mautic\UserBundle\Entity\User;
use Mautic\UserBundle\Model\RoleModel;
use MauticPlugin\MauticMcpBundle\Service\Access\AccessGuard;

class AccessRoleDeleteTool extends AbstractAccessWriteTool
{
    public function __construct(
        private EntityManagerInterface $em,
        private RoleModel $roleModel,
        private AccessGuard $guard,
        private UserHelper $userHelper
    ) {
    }

    public function name(): string
    {
        return 'access_role_delete';
    }

    public function description(): string
    {
        return 'DELETES a role (irreversible, no history) by exact "name"; "confirmName" must equal it. Refused when users or API credentials (OAuth2 clients) still have the role, when it is your own role, or when it would leave no active admin. dryRun is true by default: deletes nothing and returns what would be refused (blockedBy). The guards run in a dryRun too. The core role-delete audit entry is written when deleted. Admin caller only.';
    }

    public function annotations(): array
    {
        return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false];
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'name'        => ['type' => 'string', 'description' => 'Exact role name.'],
                'confirmName' => ['type' => 'string', 'description' => 'Must equal "name".'],
                'dryRun'      => self::dryRunProperty(),
            ],
            'required'             => ['name', 'confirmName'],
            'additionalProperties' => false,
        ];
    }

    public function call(array $args): array
    {
        if ($bad = $this->unknownArgs($args, ['name', 'confirmName', 'dryRun'])) {
            return $this->error($bad);
        }
        $dryRun = $this->dryRun($args);
        if (!is_string($args['name'] ?? null) || '' === trim($args['name']) || null === $dryRun) {
            return $this->error('"name" is required; dryRun must be a boolean.');
        }
        $caller = $this->userHelper->getUser();
        if (null !== ($refusal = $this->adminRefusal($this->guard, $caller))) {
            return $refusal;
        }
        if (($args['confirmName'] ?? null) !== $args['name']) {
            return $this->error('"confirmName" must equal "name".');
        }
        $roles = $this->em->getRepository(Role::class)->findBy(['name' => trim($args['name'])]);
        if ([] === $roles) {
            return $this->error(sprintf('No role named "%s".', $args['name']));
        }
        if (count($roles) > 1) {
            return $this->error(sprintf('Two roles are named "%s": rename one first.', $args['name']));
        }
        $role    = $roles[0];
        $blocked = [];
        $users   = $this->em->getRepository(User::class)->findBy(['role' => $role]);
        if ([] !== $users) {
            $blocked[] = sprintf('%d user(s) still have this role: move them first.', count($users));
        }
        $clients = $this->em->createQueryBuilder()->select('c.name')->from(Client::class, 'c')
            ->where('c.role = :role')->setParameter('role', $role)->orderBy('c.name')
            ->getQuery()->getSingleColumnResult();
        if ([] !== $clients) {
            $blocked[] = sprintf('API credential(s) still use this role: %s. Change their role first.', implode(', ', array_map('strval', $clients)));
        }
        $before = 0;
        $after  = 0;
        foreach ($this->em->getRepository(User::class)->findBy(['isPublished' => true]) as $user) {
            $isAdmin = $user->getRole() && $user->getRole()->isAdmin();
            $before += $isAdmin ? 1 : 0;
            $after  += $isAdmin && $user->getRole()->getId() !== $role->getId() ? 1 : 0;
        }
        $callerStays = !$caller->getRole() || $caller->getRole()->getId() !== $role->getId();
        $blocked     = array_merge($blocked, $this->guard->adminRoleBlockers(true, $callerStays, $before, $after));
        $report      = ['dryRun' => $dryRun, 'role' => $role->getName(), 'deleted' => false, 'blockedBy' => $blocked];
        if ($dryRun || [] !== $blocked) {
            return $this->ok($report);
        }

        // RoleModel dispatches ROLE_POST_DELETE; the core UserSubscriber writes the one audit entry
        $this->roleModel->deleteEntity($role);
        $report['deleted'] = true;

        return $this->ok($report);
    }
}
