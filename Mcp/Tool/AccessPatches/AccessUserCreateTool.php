<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\AccessPatches;

class AccessUserCreateTool extends AbstractAccessUserWriteTool
{
    public function name(): string
    {
        return 'access_user_create';
    }

    public function description(): string
    {
        return 'WRITES users: creates ONE new user (username, email, firstName, lastName, roleName, locale, timezone, active). Refuses when the username already exists (use access_user_update). "passwordHash" is an already-hashed password (never a plain one); without it the user gets a random password nobody knows and sendReset must be true so the person sets their own. sendReset=true SENDS an e-mail with a password-reset link to the new user (only when dryRun is false). dryRun is true by default: saves nothing and returns the report. Same guards and audit entry as access_users_apply. Admin caller only. Never returns a hash.';
    }

    public function annotations(): array
    {
        return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => true];
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => ['username' => ['type' => 'string']] + self::userProperties() + [
                'dryRun'    => self::dryRunProperty(),
                'sendReset' => ['type' => 'boolean', 'default' => false, 'description' => 'true sends a password-reset e-mail to the new user (only when dryRun is false). Required when passwordHash is not given.'],
            ],
            'required'             => ['username', 'email', 'roleName'],
            'additionalProperties' => false,
        ];
    }

    public function call(array $args): array
    {
        if ($bad = $this->unknownArgs($args, array_merge(['username', 'dryRun', 'sendReset'], self::DEFINITION_FIELDS))) {
            return $this->error($bad);
        }
        $dryRun    = $this->dryRun($args);
        $sendReset = $args['sendReset'] ?? false;
        if (!is_string($args['username'] ?? null) || '' === trim($args['username']) || null === $dryRun || !is_bool($sendReset)) {
            return $this->error('"username" is required; dryRun and sendReset must be booleans.');
        }
        $hash = $args['passwordHash'] ?? '';
        if (!is_string($hash)) {
            return $this->error('"passwordHash" must be a string.');
        }
        if ('' === $hash && !$sendReset) {
            return $this->error('Without "passwordHash", sendReset must be true: the user would have no usable password.');
        }
        if (null !== ($refusal = $this->adminRefusal($this->guard, $this->userHelper->getUser()))) {
            return $refusal;
        }
        if ($this->em->getRepository(\Mautic\UserBundle\Entity\User::class)->findOneBy(['username' => trim($args['username'])])) {
            return $this->error(sprintf('A user named "%s" already exists: use access_user_update.', trim($args['username'])));
        }
        $definition = array_intersect_key($args, array_flip(self::DEFINITION_FIELDS)) + ['username' => $args['username']];
        if ('' === $hash) {
            // never shown or stored anywhere else; the person sets their own through the reset e-mail
            $definition['passwordHash'] = password_hash(bin2hex(random_bytes(24)), PASSWORD_BCRYPT);
        }

        return $this->applyUsers([$definition], $dryRun, $sendReset, 'mcp:access_user_create');
    }
}
