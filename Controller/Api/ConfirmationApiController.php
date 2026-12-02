<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Controller\Api;

use MauticPlugin\MauticMcpBundle\Exception\AccessDefinitionException;
use MauticPlugin\MauticMcpBundle\Exception\ConfirmationException;
use MauticPlugin\MauticMcpBundle\Exception\SettingsException;
use MauticPlugin\MauticMcpBundle\Service\Confirmation\ConfirmationService;
use MauticPlugin\MauticMcpBundle\Service\Confirmation\RestConfirmationRunner;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * The answer to a dryRun confirmation key (own keys only; an unknown, expired or foreign key gives the same error).
 *
 *   GET  /api/confirmations/{key}   the pending operation: tool, args without secrets, expiresAt
 *   POST /api/confirmations/{key}   {"decision": "sim"|"não"|"yes"|"no"}: sim applies (a new report and NEW key when the data changed since the simulation), não discards
 */
class ConfirmationApiController extends AbstractController
{
    /** Argument names never shown by GET. */
    private const SECRETS = ['password', 'plainPassword', 'token', 'secret'];

    public function __construct(private ConfirmationService $confirmations, private RestConfirmationRunner $runner)
    {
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
