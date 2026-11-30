<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Mcp\Tool;

use Mautic\CoreBundle\Helper\UserHelper;
use Mautic\UserBundle\Entity\User;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Settings\SettingsContactColumnsSetTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Settings\SettingsPrefixesSetTool;
use MauticPlugin\MauticMcpBundle\Service\Settings\SettingsWriter;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('area:mcp')]
#[Group('risk:CRITICO')]
class SettingsWriteToolsTest extends TestCase
{
    private function helper(bool $admin): UserHelper
    {
        $user = $this->createMock(User::class);
        $user->method('isAdmin')->willReturn($admin);
        $h = $this->createMock(UserHelper::class);
        $h->method('getUser')->willReturn($user);

        return $h;
    }

    public function testDryRunIsTrueUnlessCallerSaysFalse(): void
    {
        $writer = $this->createMock(SettingsWriter::class);
        $writer->expects($this->exactly(2))->method('setContactColumns')
            ->willReturnCallback(function (array $c, bool $strict, bool $dryRun): array {
                static $calls = [];
                $calls[] = $dryRun;
                $this->assertSame(1 === count($calls) ? true : false, $dryRun);

                return ['saved' => false];
            });
        $tool = new SettingsContactColumnsSetTool($this->helper(true), $writer);

        $this->assertFalse($tool->call(['columns' => ['name']])['isError']);
        $this->assertFalse($tool->call(['columns' => ['name'], 'dryRun' => false])['isError']);
    }

    public function testPrefixesDefaultsToReplaceAndDryRun(): void
    {
        $writer = $this->createMock(SettingsWriter::class);
        $writer->expects($this->once())->method('setPrefixes')->with('segment', ['a%b%'], 'replace', true, '')->willReturn(['saved' => false]);

        $this->assertFalse((new SettingsPrefixesSetTool($this->helper(true), $writer))->call(['kind' => 'segment', 'prefixes' => ['a%b%']])['isError']);
    }

    public function testNonAdminAndBadArgumentsNeverReachTheWriter(): void
    {
        $writer = $this->createMock(SettingsWriter::class);
        $writer->expects($this->never())->method($this->anything());

        $this->assertTrue((new SettingsContactColumnsSetTool($this->helper(false), $writer))->call(['columns' => ['name'], 'dryRun' => false])['isError']);
        $this->assertTrue((new SettingsPrefixesSetTool($this->helper(false), $writer))->call(['kind' => 'segment', 'prefixes' => ['a'], 'dryRun' => false])['isError']);

        $admin = $this->helper(true);
        $this->assertTrue((new SettingsContactColumnsSetTool($admin, $writer))->call(['columns' => ['name'], 'dryRun' => 'no'])['isError']);
        $this->assertTrue((new SettingsContactColumnsSetTool($admin, $writer))->call(['columns' => ['name'], 'extra' => 1])['isError']);
        $this->assertTrue((new SettingsPrefixesSetTool($admin, $writer))->call(['kind' => 'segment', 'prefixes' => 'a'])['isError']);
    }
}
