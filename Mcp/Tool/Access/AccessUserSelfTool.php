<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Access;

use Mautic\CoreBundle\Helper\UserHelper;

class AccessUserSelfTool extends AbstractAccessTool
{
    public function __construct(private UserHelper $userHelper)
    {
    }

    public function name(): string
    {
        return 'access_user_self';
    }

    public function description(): string
    {
        return 'Get the user this connection is authenticated as (GET /api/users/self): profile, active flag and role (id, name, isAdmin). Read-only: changes nothing; never returns the password, its hash, tokens or API keys. No extra permission needed.';
    }

    public function inputSchema(): array
    {
        return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
    }

    public function call(array $args): array
    {
        if ($bad = $this->unknownArgs($args, [])) {
            return $this->error($bad);
        }
        $user = $this->userHelper->getUser();

        return $user instanceof \Mautic\UserBundle\Entity\User ? $this->ok(AccessFormat::user($user)) : $this->error('No authenticated user.');
    }
}
