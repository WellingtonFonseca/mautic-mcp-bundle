<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\AccessPatches;

use Mautic\CoreBundle\Helper\UserHelper;
use MauticPlugin\MauticPatchesBundle\Service\Access\AccessRoleDefinition;

class AccessRoleApplyDefinitionTool extends AbstractAccessWriteTool
{
    public function __construct(private AccessRoleDefinition $roles, private UserHelper $userHelper)
    {
    }

    public function name(): string
    {
        return 'access_role_apply_definition';
    }

    public function description(): string
    {
        return 'WRITES roles: applies ONE role definition (as exported by access_role_get_definition, usually from another instance) here, matched by name; creates the role or updates it (POST /api/access/roles/apply). mode "replace" (default) makes the role equal to the definition (permissions not in it are REMOVED, so it is destructive); "merge" only adds permissions. dryRun is true by default: it saves nothing and returns the report (created, added, removed, unknownPermissions, usersAffected, blockedBy). Guards run in a dryRun too. Admin caller only. An audit entry is written when saved.';
    }

    public function annotations(): array
    {
        return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true];
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'definition' => ['type' => 'object', 'description' => 'Role definition: name, description, isAdmin, permissions (bundle:level => names).'],
                'mode'       => ['type' => 'string', 'enum' => ['replace', 'merge'], 'default' => 'replace'],
                'dryRun'     => self::dryRunProperty(),
                'strict'     => ['type' => 'boolean', 'default' => false, 'description' => 'true: save nothing when a permission is unknown on this instance.'],
                'source'     => ['type' => 'string', 'description' => 'Free text for the audit entry, e.g. the origin instance.'],
            ],
            'required'             => ['definition'],
            'additionalProperties' => false,
        ];
    }

    public function call(array $args): array
    {
        if ($bad = $this->unknownArgs($args, ['definition', 'mode', 'dryRun', 'strict', 'source'])) {
            return $this->error($bad);
        }
        $dryRun = $this->dryRun($args);
        $strict = $args['strict'] ?? false;
        if (!is_array($args['definition'] ?? null) || null === $dryRun || !is_bool($strict)) {
            return $this->error('"definition" must be an object; dryRun and strict booleans.');
        }

        return $this->apply($this->roles, $this->userHelper->getUser(), [$args['definition']], (string) ($args['mode'] ?? AccessRoleDefinition::MODE_REPLACE), $dryRun, $strict, (string) ($args['source'] ?? ''));
    }
}
