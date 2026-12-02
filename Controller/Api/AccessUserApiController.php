<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Controller\Api;

use Mautic\UserBundle\Entity\User;
use MauticPlugin\MauticMcpBundle\Exception\AccessDefinitionException;
use MauticPlugin\MauticMcpBundle\Service\Access\AccessUserDefinition;
use MauticPlugin\MauticMcpBundle\Service\Confirmation\ConfirmationService;
use MauticPlugin\MauticMcpBundle\Service\Confirmation\RestConfirmationRunner;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The user routes of /api/access. Export and every write are for an admin only (the export carries the password hash).
 *
 *   GET  /api/access/users/definitions?roleName=
 *   POST /api/access/users/apply {definitions[], dryRun (true), sendReset (false), source}
 *   POST /api/access/users/{id}/delete
 *   POST /api/access/users/{id}/active {active: bool}
 *   POST /api/access/users/{id}/reset
 */
class AccessUserApiController extends AbstractController
{
    public function __construct(private AccessUserDefinition $users, private ConfirmationService $confirmations)
    {
    }

    public function definitionsAction(Request $request): JsonResponse
    {
        return $this->guarded(function (User $caller) use ($request): array {
            if (!$caller->isAdmin()) {
                throw new AccessDefinitionException('Only an admin can export users.', Response::HTTP_FORBIDDEN);
            }

            return $this->users->exportAll((string) $request->query->get('roleName', ''), $request->getSchemeAndHttpHost());
        });
    }

    public function applyAction(Request $request): JsonResponse
    {
        $body = json_decode($request->getContent(), true);
        if (!is_array($body) || !is_array($body['definitions'] ?? null) || [] === $body['definitions']) {
            return $this->error('Body must be a JSON object with a non-empty "definitions" list.', Response::HTTP_BAD_REQUEST);
        }
        $dryRun    = $body['dryRun'] ?? true;
        $sendReset = $body['sendReset'] ?? false;
        if (!is_bool($dryRun) || !is_bool($sendReset)) {
            return $this->error('dryRun and sendReset must be booleans.', Response::HTTP_BAD_REQUEST);
        }

        return $this->guarded(fn (User $caller): array => $this->confirmations->withKey($this->users->apply(array_values($body['definitions']), $dryRun, $sendReset, $caller, (string) ($body['source'] ?? '')), RestConfirmationRunner::ACCESS_USERS_APPLY, $body, $dryRun));
    }

    public function deleteAction(int $id): JsonResponse
    {
        return $this->guarded(fn (User $caller): array => $this->users->act($id, 'delete', $caller));
    }

    public function activeAction(Request $request, int $id): JsonResponse
    {
        $body   = json_decode($request->getContent(), true);
        $active = is_array($body) ? ($body['active'] ?? null) : null;
        if (!is_bool($active)) {
            return $this->error('Body must be {"active": true|false}.', Response::HTTP_BAD_REQUEST);
        }

        return $this->guarded(fn (User $caller): array => $this->users->act($id, 'active', $caller, $active));
    }

    public function resetAction(int $id): JsonResponse
    {
        return $this->guarded(fn (User $caller): array => $this->users->act($id, 'reset', $caller));
    }

    /**
     * @param callable(User): array<string, mixed> $work
     */
    private function guarded(callable $work): JsonResponse
    {
        $caller = $this->getUser();
        if (!$caller instanceof User) {
            return $this->error('Unauthorized.', Response::HTTP_UNAUTHORIZED);
        }

        try {
            $data = $work($caller);
        } catch (AccessDefinitionException $e) {
            return $this->error($e->getMessage(), $e->getStatus());
        }

        return new JsonResponse($data);
    }

    private function error(string $message, int $code): JsonResponse
    {
        return new JsonResponse(['errors' => [['code' => $code, 'message' => $message]]], $code);
    }
}
