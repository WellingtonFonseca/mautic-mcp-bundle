<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Service\Segment;

use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\LeadBundle\Entity\LeadList;
use Mautic\LeadBundle\Model\ListModel;
use MauticPlugin\MauticMcpBundle\DTO\SegmentRebuildResult;

/**
 * The one place that decides whether a segment may be rebuilt now and starts
 * it. Used by POST /api/segments/{id}/rebuild.
 */
class SegmentRebuilder
{
    public function __construct(
        private ListModel $listModel,
        private CorePermissions $security,
        private SegmentRebuildLauncher $launcher
    ) {
    }

    public function request(int $segmentId): SegmentRebuildResult
    {
        $segment = $this->listModel->getEntity($segmentId);

        if (null === $segment) {
            return new SegmentRebuildResult(SegmentRebuildResult::NOT_FOUND, null, "Segment {$segmentId} was not found.");
        }

        if (!$this->hasEditAccess($segment)) {
            return new SegmentRebuildResult(SegmentRebuildResult::FORBIDDEN, $segment, 'You do not have permission to edit this segment.');
        }

        if (!$segment->isPublished()) {
            return new SegmentRebuildResult(SegmentRebuildResult::NOT_PUBLISHED, $segment, "Segment {$segmentId} is not published, so it is not rebuilt.");
        }

        try {
            $this->launcher->launch($segmentId);
        } catch (\RuntimeException $e) {
            return new SegmentRebuildResult(SegmentRebuildResult::FAILED, $segment, $e->getMessage());
        }

        return new SegmentRebuildResult(SegmentRebuildResult::DISPATCHED, $segment);
    }

    /**
     * Whether the user may edit the segment (the list offers Update to who may, hidden until the segment is active).
     */
    public function hasEditAccess(LeadList $segment): bool
    {
        return $this->security->hasEntityAccess('lead:lists:editown', 'lead:lists:editother', $segment->getCreatedBy());
    }
}
