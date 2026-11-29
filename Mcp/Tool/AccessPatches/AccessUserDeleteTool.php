<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\AccessPatches;

class AccessUserDeleteTool extends AbstractAccessUserWriteTool
{
    public function name(): string
    {
        return 'access_user_delete';
    }

    public function description(): string
    {
        return 'DELETES a user (irreversible) by exact "username"; "confirmUsername" must equal it (POST /api/access/users/{id}/delete). Refused (blockedBy) when it is your own user or the last active admin. dryRun is true by default: deletes nothing and returns blockedBy; the guards run in a dryRun too. Writes one audit entry. Admin caller only.';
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
                'username'        => ['type' => 'string', 'description' => 'Exact username.'],
                'confirmUsername' => ['type' => 'string', 'description' => 'Must equal "username".'],
                'dryRun'          => self::dryRunProperty(),
            ],
            'required'             => ['username', 'confirmUsername'],
            'additionalProperties' => false,
        ];
    }

    public function call(array $args): array
    {
        if ($bad = $this->unknownArgs($args, ['username', 'confirmUsername', 'dryRun'])) {
            return $this->error($bad);
        }

        return $this->actOnUser($args, 'delete');
    }
}
