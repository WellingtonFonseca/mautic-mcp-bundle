<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Service\Segment;

use Doctrine\ORM\EntityManagerInterface;
use Mautic\CoreBundle\Helper\UserHelper;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\LeadBundle\Entity\LeadList;
use Mautic\LeadBundle\Model\ListModel;
use MauticPlugin\MauticMcpBundle\DTO\SegmentRebuildResult;
use MauticPlugin\MauticMcpBundle\Exception\SegmentQueryException;
use MauticPlugin\MauticMcpBundle\Service\Segment\SegmentRebuilder;
use MauticPlugin\MauticMcpBundle\Service\Segment\SegmentWriter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;

#[Group('area:segment')]
#[Group('risk:CRITICO')]
class SegmentWriterTest extends TestCase
{
    /** @var array<string, bool> */
    private array $grants = ['lead:lists:create' => true];
    private ListModel&MockObject $listModel;
    private SegmentRebuilder&MockObject $rebuilder;
    private FormInterface&MockObject $form;
    private SegmentWriter $writer;

    protected function setUp(): void
    {
        $security = $this->createMock(CorePermissions::class);
        $security->method('isGranted')->willReturnCallback(fn ($p) => $this->grants[$p] ?? false);
        $this->listModel = $this->createMock(ListModel::class);
        $this->listModel->method('getChoiceFields')->willReturn(['lead' => ['email' => [], 'leadlist' => []]]);
        $this->rebuilder = $this->createMock(SegmentRebuilder::class);
        $this->form      = $this->createMock(FormInterface::class);
        $this->form->method('isValid')->willReturn(true);
        $this->form->method('has')->willReturn(false);
        $this->listModel->method('createForm')->willReturn($this->form);

        $this->writer = new SegmentWriter(
            $this->createMock(EntityManagerInterface::class),
            $this->listModel,
            $security,
            $this->createMock(UserHelper::class),
            $this->createMock(FormFactoryInterface::class),
            $this->rebuilder,
        );
    }

    private function expectRefused(int $status, callable $act): void
    {
        try {
            $act();
            $this->fail('SegmentQueryException expected');
        } catch (SegmentQueryException $e) {
            $this->assertSame($status, $e->getStatus());
        }
    }

    public function testCreateWithoutPermissionIsForbiddenAndSavesNothing(): void
    {
        $this->grants = [];
        $this->listModel->expects($this->never())->method('saveEntity');

        $this->expectRefused(403, fn () => $this->writer->create(['name' => 'SegmentWriterTest · no permission'], false));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function badCreateInput(): iterable
    {
        yield 'no name' => [[]];
        yield 'isGlobal is refused' => [['name' => 'SegmentWriterTest · isGlobal', 'isGlobal' => false]];
        yield 'isPreferenceCenter is refused' => [['name' => 'SegmentWriterTest · pref', 'isPreferenceCenter' => true]];
        yield 'unknown key' => [['name' => 'SegmentWriterTest · unknown', 'foo' => 1]];
        yield 'bad alias' => [['name' => 'SegmentWriterTest · alias', 'alias' => 'Bad Alias!']];
        yield 'unknown filter field' => [['name' => 'SegmentWriterTest · field', 'filters' => [['field' => 'nope']]]];
        yield 'isPublished null' => [['name' => 'SegmentWriterTest · null', 'isPublished' => null]];
    }

    /**
     * @param array<string, mixed> $in
     */
    #[DataProvider('badCreateInput')]
    public function testCreateRejectsBadInputWith400AndSavesNothing(array $in): void
    {
        $this->listModel->expects($this->never())->method('saveEntity');

        $this->expectRefused(400, fn () => $this->writer->create($in, false));
    }

    public function testCreateDryRunReportsAndSavesNothing(): void
    {
        $this->listModel->expects($this->never())->method('saveEntity');
        $this->rebuilder->expects($this->never())->method('request');

        $report = $this->writer->create(['name' => 'SegmentWriterTest · dry run'], true);

        $this->assertTrue($report['dryRun']);
        $this->assertSame('create', $report['action']);
        $this->assertArrayNotHasKey('id', $report);
    }

    public function testCreateSavesPublicSegmentAndSkipsRebuildWithoutFilters(): void
    {
        $this->listModel->expects($this->once())->method('saveEntity')->with($this->callback(
            fn (LeadList $s) => true === $s->getIsGlobal() && false === $s->getIsPreferenceCenter()
        ));
        $this->rebuilder->expects($this->never())->method('request');

        $report = $this->writer->create(['name' => 'SegmentWriterTest · saves'], false);

        $this->assertFalse($report['dryRun']);
        $this->assertSame('not_needed', $report['rebuild']);
    }

    public function testCreateWithRebuildFalseReportsSkipped(): void
    {
        $this->rebuilder->expects($this->never())->method('request');

        $report = $this->writer->create(['name' => 'SegmentWriterTest · rebuild off'], false, false);

        $this->assertSame('skipped', $report['rebuild']);
    }

    public function testEditUnknownSegmentIs404(): void
    {
        $this->listModel->method('getEntity')->willReturn(null);

        $this->expectRefused(404, fn () => $this->writer->edit(99, ['name' => 'SegmentWriterTest · missing'], false));
    }

    public function testEditWithoutEditAccessIs403AndSavesNothing(): void
    {
        $this->listModel->method('getEntity')->willReturn(new LeadList());
        $this->rebuilder->method('hasEditAccess')->willReturn(false);
        $this->listModel->expects($this->never())->method('saveEntity');

        $this->expectRefused(403, fn () => $this->writer->edit(5, ['name' => 'SegmentWriterTest · no edit'], false));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, int}>
     */
    public static function badEdit(): iterable
    {
        yield 'empty changes' => [[], 400];
        yield 'alias change refused' => [['alias' => 'other-alias'], 400];
        yield 'isGlobal refused' => [['isGlobal' => false], 400];
        yield 'empty filters need confirmEmpty' => [['filters' => []], 422];
    }

    /**
     * @param array<string, mixed> $changes
     */
    #[DataProvider('badEdit')]
    public function testEditRejectsBadChanges(array $changes, int $status): void
    {
        $segment = new LeadList();
        $segment->setAlias('current-alias');
        $this->listModel->method('getEntity')->willReturn($segment);
        $this->rebuilder->method('hasEditAccess')->willReturn(true);
        $this->listModel->expects($this->never())->method('saveEntity');

        $this->expectRefused($status, fn () => $this->writer->edit(5, $changes, false));
    }

    public function testEditDryRunSavesNothingAndNoRebuild(): void
    {
        $segment = new LeadList();
        $segment->setAlias('current-alias');
        $this->listModel->method('getEntity')->willReturn($segment);
        $this->rebuilder->method('hasEditAccess')->willReturn(true);
        $this->listModel->expects($this->never())->method('saveEntity');
        $this->rebuilder->expects($this->never())->method('request');

        $report = $this->writer->edit(5, ['description' => 'SegmentWriterTest · dry'], true);

        $this->assertTrue($report['dryRun']);
        $this->assertSame(5, $report['id']);
        $this->assertArrayNotHasKey('rebuild', $report);
    }

    public function testEditFilterOnUnseenSegmentIs403(): void
    {
        $segment = new LeadList();
        $segment->setAlias('current-alias');
        $this->listModel->method('getEntity')->willReturnCallback(fn (int $id) => 5 === $id ? $segment : null);
        $this->rebuilder->method('hasEditAccess')->willReturn(true);
        $this->listModel->expects($this->never())->method('saveEntity');

        $this->expectRefused(403, fn () => $this->writer->edit(5, ['filters' => [['field' => 'leadlist', 'properties' => ['filter' => [42]]]]], false));
    }

    public function testEditWithNoDifferenceDoesNotSaveNorRebuild(): void
    {
        $segment = new LeadList();
        $segment->setAlias('current-alias');
        $segment->setName('SegmentWriterTest · same');
        $this->listModel->method('getEntity')->willReturn($segment);
        $this->rebuilder->method('hasEditAccess')->willReturn(true);
        $this->listModel->expects($this->never())->method('saveEntity');
        $this->rebuilder->expects($this->never())->method('request');

        $report = $this->writer->edit(5, ['name' => 'SegmentWriterTest · same'], false);

        $this->assertSame([], $report['changes']);
        $this->assertSame('not_needed', $report['rebuild']);
    }

    public function testEditRebuildOffReportsSkipped(): void
    {
        $segment = new LeadList();
        $segment->setAlias('current-alias');
        $this->listModel->method('getEntity')->willReturn($segment);
        $this->rebuilder->method('hasEditAccess')->willReturn(true);
        $this->rebuilder->expects($this->never())->method('request');

        $report = $this->writer->edit(5, ['description' => 'x'], false, false);

        $this->assertSame('skipped', $report['rebuild']);
    }

    public function testPublishedSegmentWithFiltersAsksRebuildAndReportsItsStatus(): void
    {
        $model = $this->createMock(ListModel::class);
        $model->method('getChoiceFields')->willReturn(['lead' => ['email' => []]]);
        $model->method('createForm')->willReturnCallback(function (LeadList $s) {
            $s->setFilters([['field' => 'email', 'object' => 'lead', 'type' => 'email', 'operator' => '!empty', 'properties' => ['filter' => null], 'glue' => 'and']]);

            return $this->form;
        });
        $this->rebuilder->expects($this->once())->method('request')->willReturn(new SegmentRebuildResult(SegmentRebuildResult::NOT_PUBLISHED, null));
        $security = $this->createMock(CorePermissions::class);
        $security->method('isGranted')->willReturn(true);
        $writer = new SegmentWriter($this->createMock(EntityManagerInterface::class), $model, $security, $this->createMock(UserHelper::class), $this->createMock(FormFactoryInterface::class), $this->rebuilder);

        $report = $writer->create(['name' => 'SegmentWriterTest · rebuild status', 'filters' => [['field' => 'email']]], false);

        $this->assertTrue($report['filtersChanged']);
        $this->assertSame('not_published', $report['rebuild']);
    }
}
