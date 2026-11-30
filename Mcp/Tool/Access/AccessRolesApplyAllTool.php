<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Access;

use Mautic\CoreBundle\Helper\UserHelper;
use MauticPlugin\MauticMcpBundle\Service\Access\AccessRoleDefinition;

class AccessRolesApplyAllTool extends AbstractAccessWriteTool
{
    public function __construct(private AccessRoleDefinition $roles, private UserHelper $userHelper)
    {
    }

    public function name(): string
    {
        return 'access_roles_apply_all';
    }

    public function description(): string
    {
        return 'WRITES roles: applies a LIST of role definitions (the "roles" of access_roles_export from another instance) here, matched by name, all in one transaction (POST /api/access/roles/apply). Roles missing from the list are NOT touched or deleted. mode "replace" (default) makes each listed role equal to its definition (permissions not in it are REMOVED, so it is destructive); "merge" only adds. dryRun is true by default: saves nothing, returns the per-role report. Guards run in a dryRun too. Admin caller only. An audit entry is written when saved.';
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
                'definitions' => ['type' => 'array', 'items' => self::roleDefinitionSchema('One role definition.'), 'minItems' => 1, 'description' => 'Role definitions (name, description, isAdmin, permissions).'],
                'mode'        => ['type' => 'string', 'enum' => ['replace', 'merge'], 'default' => 'replace'],
                'dryRun'      => self::dryRunProperty(),
                'strict'      => ['type' => 'boolean', 'default' => false, 'description' => 'true: save nothing when a permission is unknown on this instance.'],
                'source'      => ['type' => 'string', 'description' => 'Free text for the audit entry.'],
            ],
            'required'             => ['definitions'],
            'additionalProperties' => false,
        ];
    }

    public function call(array $args): array
    {
        if ($bad = $this->unknownArgs($args, ['definitions', 'mode', 'dryRun', 'strict', 'source'])) {
            return $this->error($bad);
        }
        $dryRun = $this->dryRun($args);
        $strict = $args['strict'] ?? false;
        if (!is_array($args['definitions'] ?? null) || [] === $args['definitions'] || null === $dryRun || !is_bool($strict)) {
            return $this->error('"definitions" must be a non-empty list; dryRun and strict booleans.');
        }

        return $this->apply($this->roles, $this->userHelper->getUser(), array_values($args['definitions']), (string) ($args['mode'] ?? AccessRoleDefinition::MODE_REPLACE), $dryRun, $strict, (string) ($args['source'] ?? ''));
    }
}
