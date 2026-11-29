<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\AccessPatches;

class AccessUsersApplyTool extends AbstractAccessUserWriteTool
{
    public function name(): string
    {
        return 'access_users_apply';
    }

    public function description(): string
    {
        return 'WRITES users: creates or updates users by username from "definitions" (the "users" list of access_users_export of another instance), keeping the same password through "passwordHash" (an already-hashed password; never a plain one, never tokens or API keys). A user that is already equal is reported unchanged, so a second apply reports no change. Users missing from the list are left alone (see onlyOnTarget). A definition is skipped (skipReasons) when its role does not exist here, the hash is unknown, or a new user has no e-mail or hash. dryRun is true by default: saves nothing and returns the report; guards (no self deactivation or own admin removal, never the last active admin) run in a dryRun too. sendReset=true SENDS an e-mail with a password-reset link to each CREATED user (default false). Writes one audit entry. Admin caller only. Never returns a hash.';
    }

    public function annotations(): array
    {
        return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => true];
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'definitions' => [
                    'type'        => 'array',
                    'minItems'    => 1,
                    'items'       => ['type' => 'object', 'properties' => ['username' => ['type' => 'string'], 'format' => ['type' => 'string']] + self::userProperties(), 'required' => ['username']],
                    'description' => 'User definitions, as exported by access_users_export.',
                ],
                'dryRun'      => self::dryRunProperty(),
                'sendReset'   => ['type' => 'boolean', 'default' => false, 'description' => 'true sends a password-reset e-mail to each created user (only when dryRun is false).'],
            ],
            'required'             => ['definitions'],
            'additionalProperties' => false,
        ];
    }

    public function call(array $args): array
    {
        if ($bad = $this->unknownArgs($args, ['definitions', 'dryRun', 'sendReset'])) {
            return $this->error($bad);
        }
        $dryRun    = $this->dryRun($args);
        $sendReset = $args['sendReset'] ?? false;
        if (!is_array($args['definitions'] ?? null) || [] === $args['definitions'] || null === $dryRun || !is_bool($sendReset)) {
            return $this->error('"definitions" must be a non-empty list; dryRun and sendReset must be booleans.');
        }

        return $this->applyUsers(array_values($args['definitions']), $dryRun, $sendReset, 'mcp:access_users_apply');
    }
}
