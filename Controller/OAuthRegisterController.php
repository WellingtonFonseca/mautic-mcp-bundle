<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Controller;

use MauticPlugin\MauticMcpBundle\Service\ClientRegistrar;
use MauticPlugin\MauticMcpBundle\Service\OAuthMetadata;
use MauticPlugin\MauticMcpBundle\Exception\RegistrationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * POST /oauth/mcp/register: public dynamic client registration (RFC 7591). Always on while the MCP integration is published; limited
 * per IP (IPv6: per /64) and globally per hour; https redirect hosts limited to an operator allowlist. Creates only clients that log in as a user (see Service/ClientRegistrar.php); no data is read.
 */
class OAuthRegisterController extends AbstractController
{
    private const MAX_BODY = 16384;

    public function __construct(private OAuthMetadata $metadata, private ClientRegistrar $registrar)
    {
    }

    public function registerAction(Request $request): Response
    {
        if (!$this->metadata->isPublished()) {
            return new Response('', Response::HTTP_NOT_FOUND);
        }
        if ($request->isMethod('OPTIONS')) {
            return $this->cors(new Response('', Response::HTTP_NO_CONTENT));
        }

        if (!$this->registrar->allow((string) $request->getClientIp())) {
            return $this->errorResponse('too_many_requests', 'Too many registrations from this address. Try again later.', Response::HTTP_TOO_MANY_REQUESTS);
        }

        $content = $request->getContent();
        $body    = strlen($content) <= self::MAX_BODY ? json_decode($content, true) : null;
        if (!is_array($body) || array_is_list($body)) {
            return $this->errorResponse('invalid_client_metadata', 'The body must be a JSON object.', Response::HTTP_BAD_REQUEST);
        }

        try {
            $registered = $this->registrar->register($body);
        } catch (RegistrationException $e) {
            return $this->errorResponse($e->getErrorCode(), $e->getMessage(), Response::HTTP_BAD_REQUEST);
        }

        return $this->noStore(new JsonResponse($registered, Response::HTTP_CREATED));
    }

    private function errorResponse(string $error, string $description, int $status): Response
    {
        return $this->noStore(new JsonResponse(['error' => $error, 'error_description' => $description], $status));
    }

    private function noStore(JsonResponse $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('Pragma', 'no-cache');

        return $this->cors($response);
    }

    private function cors(Response $response): Response
    {
        $response->headers->set('Access-Control-Allow-Origin', '*');
        $response->headers->set('Access-Control-Allow-Methods', 'POST, OPTIONS');
        $response->headers->set('Access-Control-Allow-Headers', 'Content-Type');

        return $response;
    }
}
