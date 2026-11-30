<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Service\Segment;

use MauticPlugin\MauticMcpBundle\Service\Segment\SegmentRebuildLauncher;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('area:segment')]
#[Group('risk:FLUXO')]
class SegmentRebuildLauncherTest extends TestCase
{
    public function testCommandRunsSegmentUpdateForTheIdDetached(): void
    {
        $command = (new SegmentRebuildLauncher('/srv/mautic', '/usr/bin/php'))->buildShellCommand(42);

        $this->assertSame("nohup '/usr/bin/php' '/srv/mautic/bin/console' 'mautic:segments:update' '--list-id=42' >/dev/null 2>&1 &", $command);
    }

    public function testLaunchFromMissingDirThrows(): void
    {
        $this->expectException(\RuntimeException::class);
        (new SegmentRebuildLauncher('/nonexistent-SegmentRebuildLauncherTest', '/usr/bin/php'))->launch(1);
    }
}
