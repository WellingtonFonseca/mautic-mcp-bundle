<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Service\Segment;

use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\LeadBundle\Entity\LeadList;
use Mautic\LeadBundle\Model\ListModel;
use MauticPlugin\MauticMcpBundle\DTO\SegmentRebuildResult;
use MauticPlugin\MauticMcpBundle\Service\Segment\SegmentRebuilder;
use MauticPlugin\MauticMcpBundle\Service\Segment\SegmentRebuildLauncher;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('area:segment')]
#[Group('risk:CRITICO')]
class SegmentRebuilderTest extends TestCase
{
    private function segment(bool $published): LeadList
    {
        $segment = new LeadList();
        $segment->setName('SegmentRebuilderTest · segment');
        $segment->setIsPublished($published);
        $segment->setCreatedBy(5);

        return $segment;
    }

    private function rebuilder(?LeadList $segment, bool $canEdit, SegmentRebuildLauncher $launcher): SegmentRebuilder
    {
        $model = $this->createMock(ListModel::class);
        $model->method('getEntity')->willReturn($segment);
        $security = $this->createMock(CorePermissions::class);
        $security->method('hasEntityAccess')->with('lead:lists:editown', 'lead:lists:editother', 5)->willReturn($canEdit);

        return new SegmentRebuilder($model, $security, $launcher);
    }

    public function testMissingSegmentIsNotFoundAndNothingStarts(): void
    {
        $launcher = $this->createMock(SegmentRebuildLauncher::class);
        $launcher->expects($this->never())->method('launch');

        $this->assertSame(SegmentRebuildResult::NOT_FOUND, $this->rebuilder(null, true, $launcher)->request(9)->status);
    }

    public function testNoEditAccessIsForbiddenAndNothingStarts(): void
    {
        $launcher = $this->createMock(SegmentRebuildLauncher::class);
        $launcher->expects($this->never())->method('launch');

        $this->assertSame(SegmentRebuildResult::FORBIDDEN, $this->rebuilder($this->segment(true), false, $launcher)->request(9)->status);
    }

    public function testUnpublishedSegmentIsConflictAndNothingStarts(): void
    {
        $launcher = $this->createMock(SegmentRebuildLauncher::class);
        $launcher->expects($this->never())->method('launch');

        $this->assertSame(SegmentRebuildResult::NOT_PUBLISHED, $this->rebuilder($this->segment(false), true, $launcher)->request(9)->status);
    }

    public function testPublishedEditableSegmentIsLaunched(): void
    {
        $launcher = $this->createMock(SegmentRebuildLauncher::class);
        $launcher->expects($this->once())->method('launch')->with(9);

        $this->assertSame(SegmentRebuildResult::DISPATCHED, $this->rebuilder($this->segment(true), true, $launcher)->request(9)->status);
    }

    public function testLaunchFailureIsFailedWithMessage(): void
    {
        $launcher = $this->createMock(SegmentRebuildLauncher::class);
        $launcher->method('launch')->willThrowException(new \RuntimeException('boom'));

        $result = $this->rebuilder($this->segment(true), true, $launcher)->request(9);

        $this->assertSame(SegmentRebuildResult::FAILED, $result->status);
        $this->assertSame('boom', $result->message);
    }
}
