<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Controller\Api;

use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\UserBundle\Entity\User;
use MauticPlugin\MauticMcpBundle\Exception\AccessDefinitionException;
use MauticPlugin\MauticMcpBundle\Service\Access\AccessRoleDefinition;
use MauticPlugin\MauticMcpBundle\Service\Confirmation\ConfirmationService;
use MauticPlugin\MauticMcpBundle\Service\Confirmation\RestConfirmationRunner;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The access routes: the permission catalog of this instance, the portable definition of a role (or of all roles) and the apply of a
 * definition (dryRun by default). Reading needs user:roles:view; applying needs an admin. The rules are in AccessRoleDefinition.
 *
 *   GET  /api/access/permissions
 *   GET  /api/access/roles/definition?name=
 *   GET  /api/access/roles/definitions
 *   POST /api/access/roles/apply {definition|definitions, mode replace|merge, dryRun (true), strict (false), source}
 */
class AccessRoleApiController extends AbstractController
{
    public function __construct(private AccessRoleDefinition $roles, private CorePermissions $security, private ConfirmationService $confirmations)
    {
    }

    public function permissionsAction(): JsonResponse
    {
        return $this->guarded(fn (): array => ['permissions' => $this->roles->catalog()], false);
    }

    public function definitionAction(Request $request): JsonResponse
    {
        return $this->guarded(fn (): array => $this->roles->export((string) $request->query->get('name', '')), false);
    }

    public function definitionsAction(Request $request): JsonResponse
    {
        return $this->guarded(fn (): array => $this->roles->exportAll($request->getSchemeAndHttpHost()), false);
    }

    public function applyAction(Request $request): JsonResponse
    {
        $body = json_decode($request->getContent(), true);
        if (!is_array($body) || (!isset($body['definition']) && !isset($body['definitions']))) {
            return $this->error('Body must be a JSON object with "definition" or "definitions".', Response::HTTP_BAD_REQUEST);
        }
        $definitions = isset($body['definitions']) ? $body['definitions'] : [$body['definition']];
        if (!is_array($definitions) || [] === $definitions) {
            return $this->error('"definitions" must be a non-empty list.', Response::HTTP_BAD_REQUEST);
        }
        $dryRun = $body['dryRun'] ?? true;
        $strict = $body['strict'] ?? false;
        if (!is_bool($dryRun) || !is_bool($strict)) {
            return $this->error('dryRun and strict must be booleans.', Response::HTTP_BAD_REQUEST);
        }

        return $this->guarded(function () use ($definitions, $body, $dryRun, $strict): array {
            $caller = $this->getUser();
            if (!$caller instanceof User) {
                throw new AccessDefinitionException('Unauthorized.', Response::HTTP_UNAUTHORIZED);
            }

            $report = $this->roles->apply(array_values($definitions), (string) ($body['mode'] ?? AccessRoleDefinition::MODE_REPLACE), $dryRun, $strict, $caller, (string) ($body['source'] ?? ''));

            return $this->confirmations->withKey($report, RestConfirmationRunner::ACCESS_ROLES_APPLY, ['definitions' => array_values($definitions)] + $body, $dryRun);
        }, true);
    }

    /**
     * @param callable(): array<string, mixed> $work
     */
    private function guarded(callable $work, bool $write): JsonResponse
    {
        if (!$write && !$this->security->isGranted('user:roles:view')) {
            return $this->error('You need user:roles:view.', Response::HTTP_FORBIDDEN);
        }

        try {
            $data = $work();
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
