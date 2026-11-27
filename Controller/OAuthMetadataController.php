<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Controller;

use MauticPlugin\MauticMcpBundle\Service\OAuthMetadata;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class OAuthMetadataController extends AbstractController
{
    public function __construct(private OAuthMetadata $metadata)
    {
    }

    public function protectedResourceAction(): Response
    {
        return $this->respond(fn (): array => $this->metadata->protectedResource());
    }

    public function authorizationServerAction(): Response
    {
        return $this->respond(fn (): array => $this->metadata->authorizationServer());
    }

    private function respond(callable $document): Response
    {
        if (!$this->metadata->isPublished()) {
            return new Response('', Response::HTTP_NOT_FOUND);
        }

        $response = new JsonResponse($document());
        $response->setEncodingOptions(JSON_UNESCAPED_SLASHES);
        $response->setPublic();
        $response->setMaxAge(300);

        return $response;
    }
}
