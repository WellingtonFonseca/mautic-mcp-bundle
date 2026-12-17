<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Mcp\Tool;

use MauticPlugin\MauticMcpBundle\Exception\SegmentQueryException;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Segment\SegmentsCreateTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Segment\SegmentsEditTool;
use MauticPlugin\MauticMcpBundle\Service\Segment\SegmentWriter;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('area:mcp')]
#[Group('risk:FLUXO')]
class SegmentWriteToolsTest extends TestCase
{
    public function testCreateDefaultsToDryRunAndRebuildAndReturnsWriterReport(): void
    {
        // Arrange
        $writer = $this->createMock(SegmentWriter::class);
        $writer->expects($this->once())->method('create')->with(['name' => 'S'], true, true)->willReturn(['confirmation' => 'k']);

        // Act
        $r = (new SegmentsCreateTool($writer))->call(['name' => 'S']);

        // Assert
        $this->assertFalse($r['isError']);
        $this->assertSame('k', $r['structuredContent']['confirmation']);
    }

    public function testCreateRefusesIsGlobalAndIsPreferenceCenterInput(): void
    {
        // Arrange
        $writer = $this->createMock(SegmentWriter::class);
        $writer->expects($this->never())->method($this->anything());

        // Act
        $a = (new SegmentsCreateTool($writer))->call(['name' => 'S', 'isGlobal' => false]);
        $b = (new SegmentsCreateTool($writer))->call(['name' => 'S', 'isPreferenceCenter' => true]);

        // Assert
        $this->assertTrue($a['isError']);
        $this->assertStringContainsString('Unknown argument: isGlobal', $a['content'][0]['text']);
        $this->assertTrue($b['isError']);
    }

    public function testCreateMapsCategoryZeroToNullAndPassesExplicitFlags(): void
    {
        // Arrange
        $writer = $this->createMock(SegmentWriter::class);
        $writer->expects($this->once())->method('create')->with(['name' => 'S', 'category' => null], false, false)->willReturn([]);

        // Act
        $r = (new SegmentsCreateTool($writer))->call(['name' => 'S', 'category' => 0, 'dryRun' => false, 'rebuild' => false]);

        // Assert
        $this->assertFalse($r['isError']);
    }

    public function testNonBooleanDryRunIsRejectedWithoutWriting(): void
    {
        // Arrange
        $writer = $this->createMock(SegmentWriter::class);
        $writer->expects($this->never())->method($this->anything());

        // Act
        $r = (new SegmentsCreateTool($writer))->call(['name' => 'S', 'dryRun' => 'false']);

        // Assert
        $this->assertTrue($r['isError']);
    }

    public function testWriterRuleViolationBecomesErrorResult(): void
    {
        // Arrange
        $writer = $this->createMock(SegmentWriter::class);
        $writer->method('create')->willThrowException(new SegmentQueryException('alias in use', 409));

        // Act
        $r = (new SegmentsCreateTool($writer))->call(['name' => 'S', 'alias' => 'x']);

        // Assert
        $this->assertTrue($r['isError']);
        $this->assertSame('alias in use', $r['content'][0]['text']);
    }

    public function testEditAcceptsDigitStringIdAndForwardsChanges(): void
    {
        // Arrange
        $writer = $this->createMock(SegmentWriter::class);
        $writer->expects($this->once())->method('edit')->with(7, ['name' => 'N', 'category' => null], true, true, false)->willReturn(['filtersChanged' => false]);

        // Act
        $r = (new SegmentsEditTool($writer))->call(['id' => '7', 'changes' => ['name' => 'N', 'category' => '0']]);

        // Assert
        $this->assertFalse($r['isError']);
    }

    public function testEditRejectsBadIdAndEmptyChangesWithoutWriting(): void
    {
        // Arrange
        $writer = $this->createMock(SegmentWriter::class);
        $writer->expects($this->never())->method($this->anything());
        $tool = new SegmentsEditTool($writer);

        // Act
        $a = $tool->call(['id' => 0, 'changes' => ['name' => 'N']]);
        $b = $tool->call(['id' => 1, 'changes' => []]);
        $c = $tool->call(['id' => 1, 'changes' => ['name' => 'N'], 'confirmEmpty' => 'yes']);
        $d = $tool->call(['id' => 1, 'changes' => ['name' => 'N'], 'delete' => true]);

        // Assert
        foreach ([$a, $b, $c, $d] as $r) {
            $this->assertTrue($r['isError']);
        }
    }

    public function testEditForwardsConfirmEmptyAndAliasRefusalSurfacesAsError(): void
    {
        // Arrange
        $writer = $this->createMock(SegmentWriter::class);
        $writer->expects($this->once())->method('edit')->with(3, ['alias' => 'z'], false, true, true)->willThrowException(new SegmentQueryException('alias cannot be changed', 422));

        // Act
        $r = (new SegmentsEditTool($writer))->call(['id' => 3, 'changes' => ['alias' => 'z'], 'dryRun' => false, 'confirmEmpty' => true]);

        // Assert
        $this->assertTrue($r['isError']);
        $this->assertStringContainsString('alias', $r['content'][0]['text']);
    }
}
