<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Controller;

use Mautic\PluginBundle\Helper\IntegrationHelper;
use MauticPlugin\MauticMcpBundle\Mcp\JsonRpcServer;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class McpController extends AbstractController
{
    public function __construct(private JsonRpcServer $server, private ?IntegrationHelper $integrationHelper = null)
    {
    }

    public function endpointAction(Request $request): Response
    {
        if (null !== $this->integrationHelper) {
            $integration = $this->integrationHelper->getIntegrationObject('MauticMcp');
            if (!$integration || !$integration->getIntegrationSettings()->getIsPublished()) {
                return new Response('', Response::HTTP_NOT_FOUND);
            }
        }

        if ('POST' !== $request->getMethod()) {
            return new Response('', Response::HTTP_METHOD_NOT_ALLOWED, ['Allow' => 'POST']);
        }

        $body = (string) $request->getContent();
        json_decode($body);
        if (JSON_ERROR_NONE !== json_last_error()) {
            return new JsonResponse(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32700, 'message' => 'Parse error']]);
        }

        $payload = $this->server->handle($body);

        if (null === $payload) {
            return new Response('', Response::HTTP_ACCEPTED);
        }

        // An empty result (ping) must be a JSON object ({}), not a list ([]).
        $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ([] === ($payload['result'] ?? null)) {
            $json = str_replace('"result":[]', '"result":{}', $json);
        }

        return new JsonResponse($json, Response::HTTP_OK, [], true);
    }
}
