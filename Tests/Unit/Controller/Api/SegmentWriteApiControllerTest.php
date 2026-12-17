<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Controller\Api;

use MauticPlugin\MauticMcpBundle\Controller\Api\SegmentWriteApiController;
use MauticPlugin\MauticMcpBundle\Exception\SegmentQueryException;
use MauticPlugin\MauticMcpBundle\Service\Confirmation\ConfirmationService;
use MauticPlugin\MauticMcpBundle\Service\Segment\SegmentWriter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

#[Group('area:segment')]
#[Group('risk:FLUXO')]
class SegmentWriteApiControllerTest extends TestCase
{
    private SegmentWriter&MockObject $writer;
    private ConfirmationService&MockObject $confirmations;
    private SegmentWriteApiController $controller;

    protected function setUp(): void
    {
        $this->writer        = $this->createMock(SegmentWriter::class);
        $this->confirmations = $this->createMock(ConfirmationService::class);
        $this->controller    = new SegmentWriteApiController($this->writer, $this->confirmations);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function req(array $body): Request
    {
        return new Request([], [], [], [], [], [], json_encode($body));
    }

    public function testCreateDefaultsToDryRunAndRebuildAndIssuesConfirmation(): void
    {
        $this->writer->expects($this->once())->method('create')
            ->with(['name' => 'SegmentWriteApiControllerTest · defaults'], true, true)
            ->willReturn(['dryRun' => true]);
        $this->confirmations->expects($this->once())->method('withKey')
            ->with(['dryRun' => true], 'segments_create', $this->anything(), true)
            ->willReturn(['dryRun' => true, 'confirmation' => ['key' => 'k']]);

        $response = $this->controller->createAction($this->req(['name' => 'SegmentWriteApiControllerTest · defaults']));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('k', json_decode((string) $response->getContent(), true)['confirmation']['key']);
    }

    public function testCreateRealRunPassesDryRunFalseAndStripsControlFlags(): void
    {
        $this->writer->expects($this->once())->method('create')
            ->with(['name' => 'SegmentWriteApiControllerTest · real'], false, false)
            ->willReturn(['id' => 3]);
        $this->confirmations->method('withKey')->willReturnArgument(0);

        $response = $this->controller->createAction($this->req(['name' => 'SegmentWriteApiControllerTest · real', 'dryRun' => false, 'rebuild' => false]));

        $this->assertSame(3, json_decode((string) $response->getContent(), true)['id']);
    }

    public function testCreateNonBooleanFlagsAre400AndNothingIsWritten(): void
    {
        $this->writer->expects($this->never())->method('create');

        $response = $this->controller->createAction($this->req(['name' => 'SegmentWriteApiControllerTest · flags', 'dryRun' => 'false']));

        $this->assertSame(400, $response->getStatusCode());
    }

    /**
     * @return iterable<string, array<string, mixed>>
     */
    public static function badEditBodies(): iterable
    {
        yield 'unknown top-level key' => [['changes' => ['name' => 'x'], 'foo' => 1]];
        yield 'no changes' => [[]];
        yield 'empty changes' => [['changes' => []]];
        yield 'changes not an object' => [['changes' => 'x']];
        yield 'confirmEmpty not boolean' => [['changes' => ['name' => 'x'], 'confirmEmpty' => 'yes']];
    }

    /**
     * @param array<string, mixed> $body
     */
    #[DataProvider('badEditBodies')]
    public function testEditBadBodyIs400AndNothingIsWritten(array $body): void
    {
        $this->writer->expects($this->never())->method('edit');

        $response = $this->controller->editAction($this->req($body), 4);

        $this->assertSame(400, $response->getStatusCode());
    }

    public function testEditPassesIdChangesAndDefaults(): void
    {
        $changes = ['name' => 'SegmentWriteApiControllerTest · edit'];
        $this->writer->expects($this->once())->method('edit')->with(4, $changes, true, true, false)->willReturn(['id' => 4]);
        $this->confirmations->expects($this->once())->method('withKey')
            ->with(['id' => 4], 'segments_edit', ['id' => 4, 'changes' => $changes, 'rebuild' => true, 'confirmEmpty' => false], true)
            ->willReturnArgument(0);

        $response = $this->controller->editAction($this->req(['changes' => $changes]), 4);

        $this->assertSame(200, $response->getStatusCode());
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function statuses(): iterable
    {
        yield 'forbidden' => [403];
        yield 'not found' => [404];
        yield 'alias conflict' => [409];
        yield 'empty filters' => [422];
    }

    #[DataProvider('statuses')]
    public function testWriterRefusalBecomesHttpStatusWithErrorBody(int $status): void
    {
        $this->writer->method('edit')->willThrowException(new SegmentQueryException('SegmentWriteApiControllerTest · refused', $status));

        $response = $this->controller->editAction($this->req(['changes' => ['name' => 'x']]), 4);

        $this->assertSame($status, $response->getStatusCode());
        $this->assertSame('SegmentWriteApiControllerTest · refused', json_decode((string) $response->getContent(), true)['errors'][0]['message']);
    }
}
