<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Controller\Api;

use MauticPlugin\MauticMcpBundle\Exception\AccessDefinitionException;
use MauticPlugin\MauticMcpBundle\Exception\ConfirmationException;
use MauticPlugin\MauticMcpBundle\Exception\SettingsException;
use Mautic\UserBundle\Entity\User;
use MauticPlugin\MauticMcpBundle\Service\Confirmation\ConfirmationLister;
use MauticPlugin\MauticMcpBundle\Service\Confirmation\ConfirmationService;
use MauticPlugin\MauticMcpBundle\Service\Confirmation\RestConfirmationRunner;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * The answer to a dryRun confirmation key (own keys only; an unknown, expired or foreign key gives the same error).
 *
 *   GET  /api/mcp/confirmations     the keys list (read-only): your own; an admin sees everyone's. ?key=<part of a UUID>&user=<id, admin only>&page=1&limit=30 -> {items[], total, page, limit, lookup?}
 *   GET  /api/confirmations/{key}   the pending operation: tool, args without secrets, expiresAt
 *   POST /api/confirmations/{key}   {"decision": "sim"|"não"|"yes"|"no"}: sim applies (a new report and NEW key when the data changed since the simulation), não discards
 */
class ConfirmationApiController extends AbstractController
{
    /** Argument names never shown by GET. */
    private const SECRETS = ['password', 'plainPassword', 'token', 'secret'];

    public function __construct(private ConfirmationService $confirmations, private RestConfirmationRunner $runner, private ConfirmationLister $lister)
    {
    }

    public function listAction(Request $request): JsonResponse
    {
        $caller = $this->getUser();
        if (!$caller instanceof User) {
            return new JsonResponse(['errors' => [['code' => 401, 'message' => 'Not authenticated.']]], 401);
        }
        $admin  = $caller->isAdmin();
        $user   = $request->query->get('user');
        $userId = $admin ? (is_numeric($user) ? (int) $user : null) : (int) $caller->getId();
        $key    = (string) $request->query->get('key', '');

        $result = $this->lister->list($userId, $key, (int) $request->query->get('page', 1), (int) $request->query->get('limit', 30), true);
        if (1 === preg_match('/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/', $key)) {
            $result['lookup'] = $this->lister->lookup($key, (int) $caller->getId(), $admin, true);
        }

        return new JsonResponse($result);
    }

    public function showAction(string $key): JsonResponse
    {
        try {
            $row = $this->confirmations->load($key);
        } catch (ConfirmationException $e) {
            return $this->error($e);
        }

        return new JsonResponse(['tool' => $row['tool'], 'args' => $this->withoutSecrets($row['args']), 'expiresAt' => $row['expiresAt']]);
    }

    public function answerAction(Request $request, string $key): JsonResponse
    {
        $body = json_decode($request->getContent(), true);
        try {
            $answer = $this->confirmations->answer($key, is_array($body) ? (string) ($body['decision'] ?? '') : '', $this->runner->run(...));
        } catch (ConfirmationException $e) {
            return $this->error($e);
        } catch (SettingsException|AccessDefinitionException $e) {
            return new JsonResponse(['errors' => [['code' => $e->getStatus(), 'message' => $e->getMessage()]]], $e->getStatus());
        }

        return new JsonResponse($answer);
    }

    private function error(ConfirmationException $e): JsonResponse
    {
        return new JsonResponse(['errors' => [['code' => $e->getStatus(), 'message' => $e->getMessage()]]], $e->getStatus());
    }

    /**
     * @param array<mixed> $data
     *
     * @return array<mixed>
     */
    private function withoutSecrets(array $data): array
    {
        foreach ($data as $name => $value) {
            if (is_string($name) && in_array($name, self::SECRETS, true)) {
                $data[$name] = '***';
            } elseif (is_array($value)) {
                $data[$name] = $this->withoutSecrets($value);
            }
        }

        return $data;
    }
}
