<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Mcp\Tool;

use Doctrine\ORM\AbstractQuery;
use Doctrine\ORM\EntityManagerInterface;
use Mautic\CoreBundle\Helper\CoreParametersHelper;
use Mautic\CoreBundle\Helper\UserHelper;
use Mautic\LeadBundle\Services\ContactColumnsDictionary;
use Mautic\UserBundle\Entity\User;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Settings\CampaignsPrefixesGetTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Settings\SegmentsPrefixesGetTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Settings\SettingsContactColumnsGetTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Settings\SettingsExportTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Settings\SettingsPrefixesGetTool;
use MauticPlugin\MauticMcpBundle\Service\Settings\SettingsCatalog;
use MauticPlugin\MauticMcpBundle\Service\Settings\SettingsReader;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('area:mcp')]
#[Group('risk:CRITICO')]
class SettingsToolsTest extends TestCase
{
    private function helper(bool $admin): UserHelper
    {
        $user = $this->createMock(User::class);
        $user->method('isAdmin')->willReturn($admin);
        $h = $this->createMock(UserHelper::class);
        $h->method('getUser')->willReturn($user);

        return $h;
    }

    private function reader(array $columns = ['name', 'email', 'gone']): SettingsReader
    {
        $params = $this->createMock(CoreParametersHelper::class);
        $params->method('get')->willReturnCallback(static fn (string $k, $d = null) => SettingsCatalog::CONTACT_COLUMNS === $k ? $columns : ($d ?? []));
        $dict = $this->createMock(ContactColumnsDictionary::class);
        $dict->method('getFields')->willReturn(['name' => 'Name', 'email' => 'Email', 'city' => 'City']);
        $query = $this->createMock(AbstractQuery::class);
        $query->method('getArrayResult')->willReturn([]);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('createQuery')->willReturn($query);

        return new SettingsReader(new SettingsCatalog(), $params, $dict, $em);
    }

    private function text(array $r): string
    {
        return $r['content'][0]['text'];
    }

    public function testContactColumnsListsOrderKnownFlagAndAvailable(): void
    {
        $r = (new SettingsContactColumnsGetTool($this->helper(true), $this->reader()))->call([]);

        $this->assertFalse($r['isError']);
        $this->assertSame(
            [['alias' => 'name', 'label' => 'Name', 'known' => true], ['alias' => 'email', 'label' => 'Email', 'known' => true], ['alias' => 'gone', 'label' => null, 'known' => false]],
            $r['structuredContent']['columns']
        );
        $this->assertSame(['name', 'email', 'city'], array_column($r['structuredContent']['available'], 'alias'));
    }

    public function testAllSettingsToolsRefuseNonAdminAndUnknownArguments(): void
    {
        $reader = $this->reader();
        foreach ([[SettingsContactColumnsGetTool::class, []], [SettingsPrefixesGetTool::class, []], [SettingsExportTool::class, ['keys' => ['contact_columns']]]] as [$class, $args]) {
            $denied = (new $class($this->helper(false), $reader))->call($args);
            $this->assertTrue($denied['isError'], $class);
            $this->assertSame('Only an admin can read the settings.', $this->text($denied));
            $this->assertArrayNotHasKey('structuredContent', $denied);

            $bad = (new $class($this->helper(true), $reader))->call(['bogus' => 1]);
            $this->assertTrue($bad['isError'], $class);
        }
    }

    public function testToolsAreReadOnly(): void
    {
        foreach ([new SettingsContactColumnsGetTool($this->helper(true), $this->reader()), new SettingsPrefixesGetTool($this->helper(true), $this->reader()), new SettingsExportTool($this->helper(true), $this->reader())] as $tool) {
            $this->assertTrue($tool->annotations()['readOnlyHint'], $tool->name());
        }
    }

    public function testPrefixesRejectsBadKind(): void
    {
        $r = (new SettingsPrefixesGetTool($this->helper(true), $this->reader()))->call(['kind' => 'bad']);

        $this->assertTrue($r['isError']);
        $this->assertSame('kind must be campaign or segment.', $this->text($r));
    }

    public function testPrefixesKindCampaignAndSegmentAnswerOnlyThatKindOrNeedPatches(): void
    {
        $tool = new SettingsPrefixesGetTool($this->helper(true), $this->reader());

        foreach (['campaign', 'segment'] as $kind) {
            $r = $tool->call(['kind' => $kind]);
            if (class_exists('MauticPlugin\\MauticPatchesBundle\\Service\\SegmentPrefixes')) {
                $this->assertFalse($r['isError'], $kind);
                $this->assertSame([$kind], array_keys($r['structuredContent']['kinds']));
                $this->assertSame(['prefixes', 'usage', 'unregisteredInUse'], array_keys($r['structuredContent']['kinds'][$kind]));
            } else {
                $this->assertTrue($r['isError'], $kind);
                $this->assertStringContainsString('Patches plugin', $this->text($r));
            }
        }
    }

    public function testPrefixShortcutsReturnTheSameBlockAsSettingsPrefixesGetWithKindFixed(): void
    {
        $base = new SettingsPrefixesGetTool($this->helper(true), $this->reader());
        foreach ([['campaigns_prefixes_get', new CampaignsPrefixesGetTool($this->helper(true), $this->reader()), 'campaign'], ['segments_prefixes_get', new SegmentsPrefixesGetTool($this->helper(true), $this->reader()), 'segment']] as [$name, $tool, $kind]) {
            $this->assertSame($name, $tool->name());
            $this->assertTrue($tool->annotations()['readOnlyHint'], $name);
            $this->assertFalse($tool->inputSchema()['additionalProperties'], $name);
            $this->assertSame([], (array) $tool->inputSchema()['properties'], $name);
            $this->assertSame($base->call(['kind' => $kind]), $tool->call([]), $name);
        }
    }

    public function testPrefixShortcutsRefuseNonAdminAndAnyArgumentIncludingKind(): void
    {
        foreach ([CampaignsPrefixesGetTool::class, SegmentsPrefixesGetTool::class] as $class) {
            $denied = (new $class($this->helper(false), $this->reader()))->call([]);
            $this->assertTrue($denied['isError'], $class);
            $this->assertSame('Only an admin can read the settings.', $this->text($denied));
            $this->assertArrayNotHasKey('structuredContent', $denied);

            foreach ([['bogus' => 1], ['kind' => 'segment'], ['kind' => 'campaign']] as $args) {
                $bad = (new $class($this->helper(true), $this->reader()))->call($args);
                $this->assertTrue($bad['isError'], $class.' '.json_encode($args));
                $this->assertStringNotContainsString('Patches plugin', $this->text($bad));
            }
        }
    }

    public function testExportContactColumnsOnly(): void
    {
        $r = (new SettingsExportTool($this->helper(true), $this->reader()))->call(['keys' => ['contact_columns']]);

        $this->assertFalse($r['isError']);
        $this->assertSame('mautic.settings.v1', $r['structuredContent']['format']);
        $this->assertSame(['contact_columns' => ['name', 'email', 'gone']], $r['structuredContent']['settings']);
        $this->assertSame([], $r['structuredContent']['skipped']);
    }

    public function testExportUnknownKeyIsRefusedAndListsAllowedKeys(): void
    {
        $r = (new SettingsExportTool($this->helper(true), $this->reader()))->call(['keys' => ['contact_columns', 'mailer_dsn']]);

        $this->assertTrue($r['isError']);
        $this->assertStringContainsString('Not in the allowlist: mailer_dsn', $this->text($r));
        $this->assertStringContainsString('contact_columns, campaign_prefixes, segment_prefixes', $this->text($r));
    }

    public function testExportPrefixesGroupIsRefusedWithoutPatchesAndNeverLeaksOtherKeys(): void
    {
        $r = (new SettingsExportTool($this->helper(true), $this->reader()))->call(['keys' => ['prefixes']]);

        if (class_exists('MauticPlugin\\MauticPatchesBundle\\Service\\SegmentPrefixes')) {
            $this->assertFalse($r['isError']);
            $this->assertSame(['campaign_prefixes', 'segment_prefixes'], array_keys($r['structuredContent']['settings']));
        } else {
            $this->assertTrue($r['isError']);
            $this->assertStringContainsString('Patches plugin', $this->text($r));
        }
    }

    public function testExportDefaultBundleWhenNoKeysOrEmptyKeys(): void
    {
        $tool = new SettingsExportTool($this->helper(true), $this->reader());

        foreach ([[], ['keys' => []]] as $args) {
            $r = $tool->call($args);
            $this->assertFalse($r['isError']);
            $this->assertArrayHasKey('contact_columns', $r['structuredContent']['settings']);
            $this->assertSame(
                array_keys($r['structuredContent']['settings']),
                array_values(array_diff(['contact_columns', 'campaign_prefixes', 'segment_prefixes'], array_column($r['structuredContent']['skipped'], 'key')))
            );
        }
    }
}
