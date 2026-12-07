<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Command;

use MauticPlugin\MauticMcpBundle\Command\GlossaryBuildCommand;
use MauticPlugin\MauticMcpBundle\Service\Glossary\GlossaryBuilder;
use MauticPlugin\MauticMcpBundle\Service\Glossary\GlossaryState;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

#[Group('area:mcp')]
#[Group('risk:FLUXO')]
class GlossaryBuildCommandTest extends TestCase
{
    /**
     * @return array{CommandTester, GlossaryBuilder&\PHPUnit\Framework\MockObject\MockObject}
     */
    private function tester(bool $stale, int $expectedBuilds): array
    {
        $state = $this->createMock(GlossaryState::class);
        $state->method('get')->willReturn(['builtAt' => null, 'builtBy' => null, 'stale' => $stale, 'staleSince' => null, 'entryCount' => 0, 'missingCount' => 0, 'sourceHash' => null]);
        $builder = $this->createMock(GlossaryBuilder::class);
        $builder->expects(self::exactly($expectedBuilds))->method('build')->with('cron')
            ->willReturn(['entryCount' => 5, 'missingCount' => 2, 'fieldCount' => 3, 'termCount' => 1, 'sourceHash' => 'h']);

        return [new CommandTester(new GlossaryBuildCommand($builder, $state)), $builder];
    }

    public function testIfStaleSkipsBuildWhenUpToDate(): void
    {
        [$t] = $this->tester(false, 0);
        self::assertSame(0, $t->execute(['--if-stale' => true]));
        self::assertStringContainsString('nothing built', $t->getDisplay());
    }

    public function testIfStaleBuildsWhenStale(): void
    {
        [$t] = $this->tester(true, 1);
        self::assertSame(0, $t->execute(['--if-stale' => true]));
        self::assertStringContainsString('5 entries', $t->getDisplay());
    }

    public function testWithoutFlagAlwaysBuilds(): void
    {
        [$t] = $this->tester(false, 1);
        self::assertSame(0, $t->execute([]));
    }
}
