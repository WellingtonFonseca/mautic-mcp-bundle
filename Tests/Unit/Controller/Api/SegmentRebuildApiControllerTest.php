<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Controller\Api;

use Mautic\LeadBundle\Entity\LeadList;
use MauticPlugin\MauticMcpBundle\Controller\Api\SegmentRebuildApiController;
use MauticPlugin\MauticMcpBundle\DTO\SegmentRebuildResult;
use MauticPlugin\MauticMcpBundle\Service\Segment\SegmentRebuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('area:segment')]
#[Group('risk:FLUXO')]
class SegmentRebuildApiControllerTest extends TestCase
{
    /**
     * @return iterable<string, array{string, int}>
     */
    public static function failures(): iterable
    {
        yield 'no such segment' => [SegmentRebuildResult::NOT_FOUND, 404];
        yield 'no edit access' => [SegmentRebuildResult::FORBIDDEN, 403];
        yield 'not published' => [SegmentRebuildResult::NOT_PUBLISHED, 409];
        yield 'could not start' => [SegmentRebuildResult::FAILED, 500];
    }

    #[DataProvider('failures')]
    public function testFailureStatusMapsToHttpCode(string $status, int $code): void
    {
        $rebuilder = $this->createMock(SegmentRebuilder::class);
        $rebuilder->method('request')->with(7)->willReturn(new SegmentRebuildResult($status, null, 'SegmentRebuildApiControllerTest · message'));

        $response = (new SegmentRebuildApiController($rebuilder))->rebuildAction(7);

        $this->assertSame($code, $response->getStatusCode());
        $body = json_decode((string) $response->getContent(), true);
        $this->assertSame($code, $body['errors'][0]['code']);
        $this->assertSame('SegmentRebuildApiControllerTest · message', $body['errors'][0]['message']);
    }

    public function testDispatchedIs202WithSegment(): void
    {
        $segment = $this->createMock(LeadList::class);
        $segment->method('getId')->willReturn(7);
        $segment->method('getName')->willReturn('SegmentRebuildApiControllerTest · segment');
        $rebuilder = $this->createMock(SegmentRebuilder::class);
        $rebuilder->method('request')->willReturn(new SegmentRebuildResult(SegmentRebuildResult::DISPATCHED, $segment));

        $response = (new SegmentRebuildApiController($rebuilder))->rebuildAction(7);

        $this->assertSame(202, $response->getStatusCode());
        $this->assertSame(
            ['segment' => ['id' => 7, 'name' => 'SegmentRebuildApiControllerTest · segment'], 'status' => 'dispatched'],
            json_decode((string) $response->getContent(), true)
        );
    }
}
