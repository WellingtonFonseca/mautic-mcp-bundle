<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\AccessPatches;

class AccessUserSetActiveTool extends AbstractAccessUserWriteTool
{
    public function name(): string
    {
        return 'access_user_set_active';
    }

    public function description(): string
    {
        return 'WRITES users: activates or deactivates ONE user by exact "username" (POST /api/access/users/{id}/active). A deactivated user cannot log in; data is kept. Refused (blockedBy) when it is your own user or the last active admin. dryRun is true by default: changes nothing and returns blockedBy; the guards run in a dryRun too. Writes one audit entry. Admin caller only.';
    }

    public function annotations(): array
    {
        return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true];
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'username' => ['type' => 'string', 'description' => 'Exact username.'],
                'active'   => ['type' => 'boolean', 'description' => 'true activates, false deactivates.'],
                'dryRun'   => self::dryRunProperty(),
            ],
            'required'             => ['username', 'active'],
            'additionalProperties' => false,
        ];
    }

    public function call(array $args): array
    {
        if ($bad = $this->unknownArgs($args, ['username', 'active', 'dryRun'])) {
            return $this->error($bad);
        }
        if (!is_bool($args['active'] ?? null)) {
            return $this->error('"active" is required and must be a boolean.');
        }

        return $this->actOnUser($args, 'active', $args['active']);
    }
}
