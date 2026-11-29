<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\AccessPatches;

class AccessUserSendPasswordResetTool extends AbstractAccessUserWriteTool
{
    public function name(): string
    {
        return 'access_user_send_password_reset';
    }

    public function description(): string
    {
        return 'SENDS an e-mail with a password-reset link to ONE user by exact "username" (POST /api/access/users/{id}/reset). The current password stays valid until the person uses the link. dryRun is true by default: sends nothing. When sent, one audit entry is written. Admin caller only.';
    }

    public function annotations(): array
    {
        return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => true];
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => ['username' => ['type' => 'string', 'description' => 'Exact username.'], 'dryRun' => self::dryRunProperty()],
            'required'             => ['username'],
            'additionalProperties' => false,
        ];
    }

    public function call(array $args): array
    {
        if ($bad = $this->unknownArgs($args, ['username', 'dryRun'])) {
            return $this->error($bad);
        }

        return $this->actOnUser($args, 'reset');
    }
}
