<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Service\Settings;

use Mautic\CoreBundle\Configurator\Configurator;
use Mautic\CoreBundle\Helper\CacheHelper;
use Mautic\CoreBundle\Model\AuditLogModel;
use MauticPlugin\MauticMcpBundle\Exception\SettingsException;
use MauticPlugin\MauticMcpBundle\Service\Settings\SettingsCatalog;
use MauticPlugin\MauticMcpBundle\Service\Settings\SettingsReader;
use MauticPlugin\MauticMcpBundle\Service\Settings\SettingsWriter;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;

/**
 * Real Configurator over a temp local.php: what is written is what Mautic will read back.
 */
#[Group('area:mcp')]
#[Group('risk:CRITICO')]
class SettingsWriterTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir().'/settings-writer-test-'.getmypid().'-local.php';
        file_put_contents($this->file, "<?php\n\$parameters = array(\n\t'site_url' => 'http://x',\n);\n");
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
    }

    private function configurator(bool $writable = true): Configurator
    {
        $file = $this->file;

        return new class($file, $writable) extends Configurator {
            public function __construct(string $file, private bool $writable)
            {
                $this->filename   = $file;
                $this->parameters = $this->read();
            }

            public function isFileWritable(): bool
            {
                return $this->writable;
            }
        };
    }

    private function writer(array $columns, array $prefixes, ?Configurator $configurator = null, ?CacheHelper $cache = null, ?AuditLogModel $audit = null): SettingsWriter
    {
        $reader = $this->createMock(SettingsReader::class);
        $reader->method('contactColumns')->willReturn(['available' => [['alias' => 'name'], ['alias' => 'email'], ['alias' => 'city']]]);
        $reader->method('value')->willReturnCallback(static fn (string $k): array => SettingsCatalog::CONTACT_COLUMNS === $k ? $columns : $prefixes);
        $reader->method('prefixes')->willReturn(['segment' => ['usage' => ['old ' => 0] + array_fill_keys($prefixes, 2)], 'campaign' => ['usage' => array_fill_keys($prefixes, 2)]]);

        return new SettingsWriter(new SettingsCatalog(), $reader, $configurator ?? $this->configurator(), $cache ?? $this->createMock(CacheHelper::class), $audit ?? $this->createMock(AuditLogModel::class));
    }

    private function saved(): array
    {
        $parameters = [];
        include $this->file;

        return $parameters;
    }

    public function testDryRunSavesNothingAndFileIsUntouched(): void
    {
        $before = file_get_contents($this->file);
        $cache  = $this->createMock(CacheHelper::class);
        $cache->expects($this->never())->method('refreshConfig');
        $audit = $this->createMock(AuditLogModel::class);
        $audit->expects($this->never())->method('writeToLog');

        $r = $this->writer(['name', 'email'], [], null, $cache, $audit)->setContactColumns(['email', 'name', 'city'], false, true, 'test');

        $this->assertFalse($r['saved']);
        $this->assertTrue($r['changed']);
        $this->assertSame(['email', 'name', 'city'], $r['after']);
        $this->assertSame($before, file_get_contents($this->file));
    }

    public function testContactColumnsWriteSavesRefreshesCacheAndAudits(): void
    {
        $cache = $this->createMock(CacheHelper::class);
        $cache->expects($this->once())->method('refreshConfig');
        $audit = $this->createMock(AuditLogModel::class);
        $audit->expects($this->once())->method('writeToLog')->with($this->callback(static fn (array $l): bool => 'update' === $l['action'] && 'test-src' === $l['details']['source'] && 1 === $l['details']['added']));

        $r = $this->writer(['name', 'email'], [], null, $cache, $audit)->setContactColumns(['name', 'email', 'city'], false, false, 'test-src');

        $this->assertTrue($r['saved']);
        $this->assertSame(['city'], $r['diff']['added']);
        $this->assertSame(['name', 'email', 'city'], $this->saved()[SettingsCatalog::CONTACT_COLUMNS]);
        $this->assertSame('http://x', $this->saved()['site_url'], 'other settings stay');
    }

    public function testSameValueIsNotWritten(): void
    {
        $cache = $this->createMock(CacheHelper::class);
        $cache->expects($this->never())->method('refreshConfig');
        $before = file_get_contents($this->file);

        $r = $this->writer(['name', 'email'], [])->setContactColumns(['name', 'email'], false, false, '');

        $this->assertFalse($r['changed']);
        $this->assertFalse($r['saved']);
        $this->assertSame($before, file_get_contents($this->file));
    }

    public function testUnknownAndRepeatedColumnsAreSkippedWithWarningOrRefusedWhenStrict(): void
    {
        $w = $this->writer(['name'], []);
        $r = $w->setContactColumns(['name', 'ghost', 'name', 'email'], false, true, '');
        $this->assertSame(['name', 'email'], $r['after']);
        $this->assertCount(2, $r['warnings']);

        $this->expectException(SettingsException::class);
        $this->expectExceptionCode(422);
        $w->setContactColumns(['name', 'ghost'], true, false, '');
    }

    public function testOnlyUnknownColumnsSaveNothing(): void
    {
        $this->expectException(SettingsException::class);
        $this->writer(['name'], [])->setContactColumns(['ghost'], false, false, '');
    }

    public function testNotWritableFileFailsEvenInDryRun(): void
    {
        try {
            $this->writer(['name'], [], $this->configurator(false))->setContactColumns(['name'], false, true, '');
            $this->fail('expected SettingsException');
        } catch (SettingsException $e) {
            $this->assertSame(503, $e->getCode());
        }
    }

    public function testPrefixWithPercentIsEscapedInFileAndReadsBackUnescaped(): void
    {
        $r = $this->writer([], ['old'])->setPrefixes('segment', ['a%b%'], 'replace', false, 'test');

        $this->assertTrue($r['saved']);
        $this->assertStringContainsString("'a%%b%%'", file_get_contents($this->file), 'local.php holds the escaped form');
        $stored = $this->saved()[SettingsCatalog::SEGMENT_PREFIXES];
        $this->assertSame(['a%%b%%'], $stored);
        // what the container does with local.php parameters: the settings read gets the literal back
        $this->assertSame(['a%b%'], (new ParameterBag([SettingsCatalog::SEGMENT_PREFIXES => $stored]))->unescapeValue($stored));
        $this->assertSame(['a%b%'], $r['after'], 'report shows the literal value, not the escaped one');
    }

    public function testPrefixReplaceWarnsAboutRemovedPrefixInUseAndMergeKeepsOld(): void
    {
        $r = $this->writer([], ['used', 'other'])->setPrefixes('campaign', ['other', 'new'], 'replace', true, '');
        $this->assertSame(['other', 'new'], $r['after']);
        $this->assertStringContainsString('"used" was removed', $r['warnings'][0]);

        $r = $this->writer([], ['used', 'other'])->setPrefixes('campaign', ['new', 'other'], 'merge', true, '');
        $this->assertSame(['used', 'other', 'new'], $r['after']);
        $this->assertSame([], $r['warnings']);
    }

    public function testBadKindModeAndValuesAreRefused(): void
    {
        $w = $this->writer([], []);
        foreach ([
            fn () => $w->setPrefixes('email', ['x'], 'replace', true, ''),
            fn () => $w->setPrefixes('segment', ['x'], 'append', true, ''),
            fn () => $w->setPrefixes('segment', ['has space'], 'replace', true, ''),
            fn () => $w->setPrefixes('segment', ['a', 'a'], 'replace', true, ''),
            fn () => $w->setContactColumns([], false, true, ''),
        ] as $i => $call) {
            try {
                $call();
                $this->fail('case '.$i.' not refused');
            } catch (SettingsException $e) {
                $this->assertContains($e->getCode(), [400, 422], 'case '.$i);
            }
        }
    }
}
