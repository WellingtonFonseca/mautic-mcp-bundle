<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Controller\Api;

use MauticPlugin\MauticMcpBundle\Exception\FieldQueryException;
use MauticPlugin\MauticMcpBundle\Service\Field\FieldReader;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Read-only custom field routes the fields_usage and fields_get_definition tools wrap (FieldReader checks lead:fields:view first).
 *
 *   GET /api/mcp/fields/{object}/{alias}/usage   200 {object, alias, usedInSegment, segmentCount, segments[{id,name}], segmentsHidden}
 *   GET /api/mcp/fields/{object}/definition      200 {object, definitionVersion, count, fields[]}; ?aliases=a,b exports only those
 *   400 bad input, 403 no permission, 404 unknown alias
 */
class FieldsApiController extends AbstractController
{
    public function __construct(private FieldReader $reader)
    {
    }

    public function usageAction(string $object, string $alias): JsonResponse
    {
        return $this->answer(fn (): array => $this->reader->usage(['object' => $object, 'alias' => $alias]));
    }

    public function definitionAction(Request $request, string $object): JsonResponse
    {
        $args    = ['object' => $object];
        $aliases = (string) $request->query->get('aliases', '');
        if ('' !== trim($aliases)) {
            $args['aliases'] = array_map('trim', explode(',', $aliases));
        }

        return $this->answer(fn (): array => $this->reader->definition($args));
    }

    /**
     * @param callable(): array<string, mixed> $run
     */
    private function answer(callable $run): JsonResponse
    {
        try {
            return new JsonResponse($run());
        } catch (FieldQueryException $e) {
            return new JsonResponse(['errors' => [['code' => $e->getStatus(), 'message' => $e->getMessage()]]], $e->getStatus());
        }
    }
}
