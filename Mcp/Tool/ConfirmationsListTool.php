<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool;

use Mautic\CoreBundle\Helper\UserHelper;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Access\AbstractAccessTool;
use MauticPlugin\MauticMcpBundle\Service\Confirmation\ConfirmationLister;

/**
 * Lists the caller's own dryRun confirmation keys (GET /api/mcp/confirmations, own keys only).
 */
class ConfirmationsListTool extends AbstractAccessTool
{
    public function __construct(private UserHelper $userHelper, private ConfirmationLister $lister)
    {
    }

    public function name(): string
    {
        return 'confirmations_list';
    }

    public function description(): string
    {
        return 'Read-only: changes nothing. Lists YOUR OWN pending dryRun confirmation keys (never other users\', even for an admin; the "Chaves de confirmação" screen and GET /api/mcp/confirmations show more to an admin). Each item: key (UUID), tool, summary of the stored arguments (secrets masked), user, client (OAuth client name), channel (mcp|rest), createdAt, expiresAt, status (pending|expired; keys live 7 days), answerableHere (true when confirm_action in THIS session, same user and OAuth client, would accept the key; false means "unknown key" would be returned for it). Use it to check whether a key exists before saying it does not. "key" filters by part of a key; with a full UUID the answer also has lookup.state: found or missing (missing = never existed, expired and removed, or not yours). To apply or discard a key use confirm_action.';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'key'   => ['type' => 'string', 'description' => 'Part of a key (or a full UUID) to look for.'],
                'page'  => ['type' => 'integer', 'minimum' => 1, 'description' => 'Page, default 1.'],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => ConfirmationLister::MAX_LIMIT, 'description' => 'Items per page, default 30.'],
            ],
            'additionalProperties' => false,
        ];
    }

    public function call(array $args): array
    {
        if ($bad = $this->unknownArgs($args, ['key', 'page', 'limit'])) {
            return $this->error($bad);
        }
        $user = $this->userHelper->getUser();
        if (!$user || !$user->getId()) {
            return $this->error('Not authenticated.');
        }
        $key = is_string($args['key'] ?? null) ? $args['key'] : '';

        $result = $this->lister->list((int) $user->getId(), $key, (int) ($args['page'] ?? 1), (int) ($args['limit'] ?? 30), true);
        if (1 === preg_match('/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/', $key)) {
            $result['lookup'] = $this->lister->lookup($key, (int) $user->getId(), false, true);
        }

        return $this->ok($result);
    }
}
