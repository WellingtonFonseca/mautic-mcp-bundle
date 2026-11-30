<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Controller\Api;

use MauticPlugin\MauticMcpBundle\Exception\SegmentQueryException;
use MauticPlugin\MauticMcpBundle\Service\Segment\SegmentReader;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * The read-only segment query routes that Mautic's own API lacks. They answer exactly what the segment MCP tools answer (same
 * SegmentReader, which also checks lead:lists:view*, plus lead:leads:view* for the contacts). Nothing here writes.
 *
 *   GET /api/segments/list/overview?search=&publishedOnly=&start=&limit=   segments with the cached contact count
 *                                                                          ("overview" alone would be taken as {id} by core)
 *   GET /api/segments/{id}/stats?dateFrom=&dateTo=                         contacts added/removed/total per day
 *   GET /api/segments/{id}/usage                                           campaigns, segments and e-mails that use it
 *   GET /api/segments/{id}/contacts?start=&limit=&manual=                  id, email, name of the members
 *
 * Errors: 400 bad argument, 403 no permission, 404 no such segment.
 */
class SegmentApiController extends AbstractController
{
    public function __construct(private SegmentReader $reader)
    {
    }

    public function overviewAction(Request $request): JsonResponse
    {
        return $this->answer(fn (): array => $this->reader->overview($request->query->all()));
    }

    public function statsAction(Request $request, int $id): JsonResponse
    {
        return $this->answer(fn (): array => $this->reader->stats($id, $request->query->all()));
    }

    public function usageAction(int $id): JsonResponse
    {
        return $this->answer(fn (): array => $this->reader->usage($id));
    }

    public function contactsAction(Request $request, int $id): JsonResponse
    {
        return $this->answer(fn (): array => $this->reader->contacts($id, $request->query->all()));
    }

    /**
     * @param callable(): array<string, mixed> $work
     */
    private function answer(callable $work): JsonResponse
    {
        try {
            return new JsonResponse($work());
        } catch (SegmentQueryException $e) {
            return new JsonResponse(['errors' => [['code' => $e->getStatus(), 'message' => $e->getMessage()]]], $e->getStatus());
        }
    }
}
