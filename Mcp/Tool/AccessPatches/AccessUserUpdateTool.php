<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\AccessPatches;

use MauticPlugin\MauticPatchesBundle\Exception\AccessDefinitionException;

class AccessUserUpdateTool extends AbstractAccessUserWriteTool
{
    public function name(): string
    {
        return 'access_user_update';
    }

    public function description(): string
    {
        return 'WRITES users: changes ONE existing user found by exact "username": only the fields you send (email, firstName, lastName, position, timezone, locale, signature, roleName, active) change; "passwordHash" (an already-hashed password, never a plain one) replaces the password, omit it to keep it. Cannot rename. Refuses an unknown username (use access_user_create). dryRun is true by default: saves nothing and returns the report (changes). Guards run in a dryRun too: no self deactivation or own admin removal, never the last active admin. Writes one audit entry. Admin caller only. Never returns a hash.';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => ['username' => ['type' => 'string', 'description' => 'Exact username of the user to change.']] + self::userProperties() + ['dryRun' => self::dryRunProperty()],
            'required'             => ['username'],
            'additionalProperties' => false,
        ];
    }

    public function call(array $args): array
    {
        if ($bad = $this->unknownArgs($args, array_merge(['username', 'dryRun'], self::DEFINITION_FIELDS))) {
            return $this->error($bad);
        }
        $dryRun = $this->dryRun($args);
        if (!is_string($args['username'] ?? null) || '' === trim($args['username']) || null === $dryRun) {
            return $this->error('"username" is required; dryRun must be a boolean.');
        }
        if (null !== ($refusal = $this->adminRefusal($this->guard, $this->userHelper->getUser()))) {
            return $refusal;
        }
        if (null === $this->findUser($args['username'])) {
            return $this->error(sprintf('No single user named "%s": use access_user_create.', $args['username']));
        }
        try {
            // the exported definition of this one user is the base; the hash in it is kept in-process and never returned
            $current = null;
            foreach ($this->users->exportAll('')['users'] as $definition) {
                if ($definition['username'] === trim($args['username'])) {
                    $current = $definition;
                }
            }
        } catch (AccessDefinitionException $e) {
            return $this->error($e->getMessage());
        }
        if (null === $current) {
            return $this->error(sprintf('No user named "%s".', $args['username']));
        }
        foreach (self::DEFINITION_FIELDS as $field) {
            if (array_key_exists($field, $args)) {
                $current[$field] = $args[$field];
            }
        }

        return $this->applyUsers([$current], $dryRun, false, 'mcp:access_user_update');
    }
}
