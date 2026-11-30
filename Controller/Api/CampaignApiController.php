<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Controller\Api;

use MauticPlugin\MauticMcpBundle\Exception\SegmentQueryException;
use MauticPlugin\MauticMcpBundle\Service\Campaign\CampaignReader;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * The read-only campaign query route that Mautic's own API lacks. It answers exactly what the campaign_stats MCP tool answers (same
 * CampaignReader, which also checks campaign:campaigns:view*). Nothing here writes.
 *
 *   GET /api/campaigns/{id}/stats?dateFrom=&dateTo=   contacts active/removed, per event triggered/nonActionPath/failed/scheduled/overdue
 *
 * Errors: 400 bad argument, 403 no permission, 404 no such campaign.
 */
class CampaignApiController extends AbstractController
{
    public function __construct(private CampaignReader $reader)
    {
    }

    public function statsAction(Request $request, int $id): JsonResponse
    {
        try {
            return new JsonResponse($this->reader->stats($id, $request->query->all()));
        } catch (SegmentQueryException $e) {
            return new JsonResponse(['errors' => [['code' => $e->getStatus(), 'message' => $e->getMessage()]]], $e->getStatus());
        }
    }
}
