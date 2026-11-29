<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\AccessPatches;

use Doctrine\ORM\EntityManagerInterface;
use Mautic\CoreBundle\Helper\UserHelper;
use Mautic\UserBundle\Entity\Role;
use MauticPlugin\MauticPatchesBundle\Service\Access\AccessGuard;
use MauticPlugin\MauticPatchesBundle\Service\Access\AccessRoleDefinition;

class AccessRoleCreateTool extends AbstractAccessWriteTool
{
    public function __construct(private AccessRoleDefinition $roles, private EntityManagerInterface $em, private AccessGuard $guard, private UserHelper $userHelper)
    {
    }

    public function name(): string
    {
        return 'access_role_create';
    }

    public function description(): string
    {
        return 'WRITES roles: creates ONE new role (name, description, isAdmin, permissions as bundle:level => names). Refuses when a role with that name already exists (use access_role_update). dryRun is true by default: saves nothing and returns the report. Same guards and audit entry as the apply tools. Admin caller only.';
    }

    public function annotations(): array
    {
        return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false];
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'name'        => ['type' => 'string'],
                'description' => ['type' => 'string'],
                'isAdmin'     => ['type' => 'boolean', 'default' => false],
                'permissions' => ['type' => 'object', 'description' => 'bundle:level => list of permission names (see access_permissions_catalog). Ignored when isAdmin.'],
                'dryRun'      => self::dryRunProperty(),
            ],
            'required'             => ['name'],
            'additionalProperties' => false,
        ];
    }

    public function call(array $args): array
    {
        if ($bad = $this->unknownArgs($args, ['name', 'description', 'isAdmin', 'permissions', 'dryRun'])) {
            return $this->error($bad);
        }
        $dryRun = $this->dryRun($args);
        if (!is_string($args['name'] ?? null) || '' === trim($args['name']) || null === $dryRun) {
            return $this->error('"name" is required; dryRun must be a boolean.');
        }
        if (null !== ($refusal = $this->adminRefusal($this->guard, $this->userHelper->getUser()))) {
            return $refusal;
        }
        if ($this->em->getRepository(Role::class)->findOneBy(['name' => trim($args['name'])])) {
            return $this->error(sprintf('A role named "%s" already exists: use access_role_update.', trim($args['name'])));
        }
        $definition = ['name' => $args['name'], 'description' => $args['description'] ?? '', 'isAdmin' => $args['isAdmin'] ?? false, 'permissions' => $args['permissions'] ?? []];

        return $this->apply($this->roles, $this->userHelper->getUser(), [$definition], AccessRoleDefinition::MODE_REPLACE, $dryRun, false, 'mcp:access_role_create');
    }
}
