<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Controller\Api;

use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use MauticPlugin\MauticMcpBundle\Service\Glossary\GlossaryBuilder;
use MauticPlugin\MauticMcpBundle\Service\Glossary\GlossaryReader;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The built AI glossary (field meanings from the field descriptions and the free terms).
 *
 *   GET  /api/mcp/glossary        read only; query: search, object (contact|company|custom_object), customObject, missingOnly (1|true), limit (50, max 200), offset.
 *                                 200 {builtAt, stale, staleSince, missingCount, total, limit, offset, entries[]}; never builds. 403 no lead:fields:view
 *   POST /api/mcp/glossary/build  rebuilds the glossary (it only rewrites the derived glossary tables; idempotent). 200 {entryCount, missingCount, fieldCount, termCount}.
 *                                 403 no lead:fields:full
 */
class GlossaryApiController extends AbstractController
{
    public function __construct(private CorePermissions $security, private GlossaryReader $reader, private GlossaryBuilder $builder)
    {
    }

    public function listAction(Request $request): JsonResponse
    {
        if (!$this->security->isGranted('lead:fields:view')) {
            return $this->denied('lead:fields:view');
        }
        $query = $request->query->all();
        $query['missingOnly'] = in_array(strtolower((string) ($query['missingOnly'] ?? '')), ['1', 'true', 'yes'], true);

        return new JsonResponse($this->reader->search($query));
    }

    public function buildAction(): JsonResponse
    {
        if (!$this->security->isGranted('lead:fields:full')) {
            return $this->denied('lead:fields:full');
        }

        return new JsonResponse($this->builder->build('api'));
    }

    private function denied(string $permission): JsonResponse
    {
        return new JsonResponse(
            ['errors' => [['code' => Response::HTTP_FORBIDDEN, 'message' => 'Permission denied: '.$permission.' is required.']]],
            Response::HTTP_FORBIDDEN
        );
    }
}
