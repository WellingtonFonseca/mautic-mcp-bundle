<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Mcp\Tool;

use MauticPlugin\MauticMcpBundle\Exception\SegmentQueryException;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Campaign\CampaignContactsTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Campaign\CampaignGetTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Campaign\CampaignsListTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Campaign\CampaignStatsTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Campaign\ContactCampaignEventsTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Campaign\ContactCampaignsTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Segment\ContactSegmentsTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Shortcut\CampaignHealthTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Shortcut\ContactJourneyTool;
use MauticPlugin\MauticMcpBundle\Service\Campaign\CampaignReader;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('area:mcp')]
#[Group('risk:CRITICO')]
class CampaignToolsTest extends TestCase
{
    public function testGetToolReturnsReaderAnswerAsStructuredContent(): void
    {
        $reader = $this->createMock(CampaignReader::class);
        $reader->expects($this->once())->method('get')->with(5)->willReturn(['campaign' => ['id' => 5]]);

        $r = (new CampaignGetTool($reader))->call(['id' => '5']);

        $this->assertFalse($r['isError']);
        $this->assertSame(['campaign' => ['id' => 5]], $r['structuredContent']);
        $this->assertSame('{"campaign":{"id":5}}', $r['content'][0]['text']);
    }

    public function testToolsRejectUnknownArgumentAndBadIdWithoutCallingReader(): void
    {
        $reader = $this->createMock(CampaignReader::class);
        $reader->expects($this->never())->method($this->anything());

        foreach ([new CampaignGetTool($reader), new CampaignStatsTool($reader), new CampaignContactsTool($reader)] as $tool) {
            $this->assertTrue($tool->call(['id' => 1, 'delete' => true])['isError']);
            $this->assertStringContainsString('"id" is required', $tool->call([])['content'][0]['text']);
            $this->assertTrue($tool->call(['id' => 'abc'])['isError']);
            $this->assertTrue($tool->call(['id' => 1.5])['isError']);
        }
        $this->assertTrue((new CampaignsListTool($reader))->call(['bogus' => 1])['isError']);
    }

    public function testReaderErrorBecomesIsErrorResultWithItsMessage(): void
    {
        $reader = $this->createMock(CampaignReader::class);
        $reader->method('overview')->willThrowException(new SegmentQueryException('You do not have permission to view campaigns.', 403));
        $reader->method('contactCampaigns')->willThrowException(new SegmentQueryException('Contact 9 was not found.', 404));

        $a = (new CampaignsListTool($reader))->call([]);
        $b = (new ContactCampaignsTool($reader))->call(['contactId' => 9]);

        $this->assertTrue($a['isError']);
        $this->assertSame('You do not have permission to view campaigns.', $a['content'][0]['text']);
        $this->assertTrue($b['isError']);
        $this->assertArrayNotHasKey('structuredContent', $b);
    }

    public function testAllCampaignToolsAreReadOnly(): void
    {
        $reader = $this->createMock(CampaignReader::class);
        foreach ([new CampaignsListTool($reader), new CampaignGetTool($reader), new CampaignStatsTool($reader), new CampaignContactsTool($reader), new ContactCampaignsTool($reader), new ContactCampaignEventsTool($reader)] as $tool) {
            $a = $tool->annotations();
            $this->assertTrue($a['readOnlyHint'], $tool->name());
            $this->assertFalse($a['destructiveHint'], $tool->name());
            $this->assertMatchesRegularExpression('/^[a-z_]+$/', $tool->name());
        }
    }

    public function testCampaignHealthJoinsAndListsEventsNeedingAttention(): void
    {
        $reader = $this->createMock(CampaignReader::class);
        $reader->method('get')->willReturn(['campaign' => ['id' => 1]]);
        $reader->method('stats')->willReturn(['id' => 1, 'events' => [
            ['id' => 1, 'name' => 'ok', 'failed' => 0, 'overdue' => 0],
            ['id' => 2, 'name' => 'failing', 'failed' => 3, 'overdue' => 0],
            ['id' => 3, 'name' => 'late', 'failed' => 0, 'overdue' => 2],
        ]]);
        $tool = new CampaignHealthTool(new CampaignGetTool($reader), new CampaignStatsTool($reader));

        $r = $tool->call(['id' => 1]);

        $this->assertFalse($r['isError']);
        $this->assertSame(['id' => 1], $r['structuredContent']['campaign']['campaign']);
        $this->assertSame([
            ['eventId' => 2, 'name' => 'failing', 'failed' => 3, 'overdue' => 0],
            ['eventId' => 3, 'name' => 'late', 'failed' => 0, 'overdue' => 2],
        ], $r['structuredContent']['attention']);
        $this->assertTrue($tool->call(['id' => 1, 'x' => 1])['isError']);
    }

    public function testCampaignHealthReturnsFirstFailureAsIs(): void
    {
        $reader = $this->createMock(CampaignReader::class);
        $reader->method('get')->willThrowException(new SegmentQueryException('Campaign 1 was not found.', 404));
        $reader->method('stats')->willReturn(['id' => 1, 'events' => []]);
        $tool = new CampaignHealthTool(new CampaignGetTool($reader), new CampaignStatsTool($reader));

        $r = $tool->call(['id' => 1]);

        $this->assertTrue($r['isError']);
        $this->assertSame('Campaign 1 was not found.', $r['content'][0]['text']);
    }

    public function testContactJourneyJoinsThreeToolsAndForwardsLimitToEvents(): void
    {
        $reader = $this->createMock(CampaignReader::class);
        $reader->method('contactCampaigns')->with(4)->willReturn(['contactId' => 4, 'count' => 0, 'campaigns' => []]);
        $reader->expects($this->once())->method('contactEvents')->with(4, ['contactId' => 4, 'limit' => 3])->willReturn(['contactId' => 4, 'events' => []]);
        $segments = $this->createMock(ContactSegmentsTool::class);
        $segments->expects($this->once())->method('call')->with(['contactId' => 4])->willReturn(['isError' => false, 'structuredContent' => ['segments' => []]]);

        $r = (new ContactJourneyTool($segments, new ContactCampaignsTool($reader), new ContactCampaignEventsTool($reader)))->call(['contactId' => 4, 'limit' => 3]);

        $this->assertFalse($r['isError']);
        $this->assertSame(['segments', 'campaigns', 'events', 'contactId'], array_keys($r['structuredContent']));
    }

    public function testContactJourneyWithoutCampaignPermissionReturnsTheCampaign403(): void
    {
        $reader = $this->createMock(CampaignReader::class);
        $reader->method('contactCampaigns')->willReturn(['contactId' => 4, 'count' => 0, 'campaigns' => []]);
        $reader->method('contactEvents')->willThrowException(new SegmentQueryException('You do not have permission to view campaigns (campaign:campaigns:view*).', 403));
        $segments = $this->createMock(ContactSegmentsTool::class);
        $segments->method('call')->willReturn(['isError' => false, 'structuredContent' => ['segments' => []]]);
        $tool = new ContactJourneyTool($segments, new ContactCampaignsTool($reader), new ContactCampaignEventsTool($reader));

        $r = $tool->call(['contactId' => 4]);

        $this->assertTrue($r['isError']);
        $this->assertStringContainsString('campaign:campaigns:view*', $r['content'][0]['text']);
        $this->assertTrue($tool->call(['contactId' => 4, 'x' => 1])['isError']);
    }
}
