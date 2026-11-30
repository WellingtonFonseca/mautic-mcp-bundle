<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Service\Settings;

use Doctrine\ORM\EntityManagerInterface;
use Mautic\CoreBundle\Configurator\Configurator;
use Mautic\CoreBundle\Helper\CacheHelper;
use Mautic\CoreBundle\Helper\CoreParametersHelper;
use Mautic\CoreBundle\Model\AuditLogModel;
use Mautic\LeadBundle\Services\ContactColumnsDictionary;
use MauticPlugin\MauticMcpBundle\Exception\SettingsException;
use MauticPlugin\MauticMcpBundle\Service\Settings\SettingsCatalog;
use MauticPlugin\MauticMcpBundle\Service\Settings\SettingsReader;
use MauticPlugin\MauticMcpBundle\Service\Settings\SettingsReplicator;
use MauticPlugin\MauticMcpBundle\Service\Settings\SettingsWriter;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * settings-scalar-roundtrip: export -> strict apply of one-value settings with empty values (empty text exports '', only the
 * reply-to exports null, email/locale/timezone refuse ''), through the real reader, writer and replicator over a temp local.php.
 */
#[Group('area:mcp')]
#[Group('risk:CRITICO')]
class SettingsScalarRoundTripTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir().'/settings-scalar-roundtrip-'.getmypid().'-local.php';
        file_put_contents($this->file, "<?php\n\$parameters = array(\n\t'site_url' => 'http://x',\n);\n");
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
    }

    private function configurator(): Configurator
    {
        $file = $this->file;

        return new class($file) extends Configurator {
            public function __construct(string $file)
            {
                $this->filename   = $file;
                $this->parameters = $this->read();
            }

            public function isFileWritable(): bool
            {
                return true;
            }
        };
    }

    /** @param array<string, mixed> $params */
    private function reader(array $params): SettingsReader
    {
        $helper = $this->createMock(CoreParametersHelper::class);
        $helper->method('get')->willReturnCallback(static fn (string $k, $d = null) => array_key_exists($k, $params) ? $params[$k] : $d);

        return new SettingsReader(new SettingsCatalog(), $helper, $this->createMock(ContactColumnsDictionary::class), $this->createMock(EntityManagerInterface::class));
    }

    private function replicator(SettingsReader $reader): SettingsReplicator
    {
        $writer = new SettingsWriter(new SettingsCatalog(), $reader, $this->configurator(), $this->createMock(CacheHelper::class), $this->createMock(AuditLogModel::class));

        return new SettingsReplicator(new SettingsCatalog(), $writer);
    }

    private function saved(): array
    {
        $parameters = [];
        include $this->file;

        return $parameters;
    }

    public function testEmptyTextSettingsExportAsEmptyStringAndReplyToAsNull(): void
    {
        $reader = $this->reader(['mailer_from_name' => '', 'date_format_full' => '', 'date_format_short' => '', 'date_format_dateonly' => '', 'date_format_timeonly' => '', 'mailer_reply_to_email' => '']);

        $export = $reader->export(['sender', 'locale_time'])['settings'];

        $this->assertSame('', $export['mailer_from_name']);
        foreach (['date_format_full', 'date_format_short', 'date_format_dateonly', 'date_format_timeonly'] as $key) {
            $this->assertSame('', $export[$key], $key);
        }
        $this->assertNull($export['mailer_reply_to_email']);
    }

    public function testStrictRoundTripAppliesEmptyValuesAndWritesThem(): void
    {
        $source = $this->reader(['mailer_from_name' => '', 'date_format_full' => '', 'date_format_short' => '', 'date_format_dateonly' => '', 'date_format_timeonly' => '', 'mailer_reply_to_email' => '']);
        $payload = $source->export(['mailer_from_name', 'mailer_reply_to_email', 'date_format_full', 'date_format_short', 'date_format_dateonly', 'date_format_timeonly']);

        // The target instance has real values: apply must replace them with the empty ones.
        $target = $this->reader(['mailer_from_name' => 'Acme', 'mailer_reply_to_email' => 'reply@acme.test', 'date_format_full' => 'Y', 'date_format_short' => 'Y', 'date_format_dateonly' => 'Y', 'date_format_timeonly' => 'Y']);
        $result = $this->replicator($target)->replicate($payload, null, [], true, false, 'test', true);

        $this->assertTrue($result['saved']);
        $this->assertSame([], array_values(array_filter($result['results'], static fn (array $r): bool => isset($r['error']))));
        $saved = $this->saved();
        // Configurator::render() skips '' values: the key must still reach local.php, or the next read falls back to the default (not '').
        foreach (['mailer_from_name', 'date_format_full', 'date_format_short', 'date_format_dateonly', 'date_format_timeonly'] as $key) {
            $this->assertArrayHasKey($key, $saved, $key.' was applied as empty but is absent from local.php');
            $this->assertSame('', $saved[$key], $key);
        }
        $this->assertNull($saved['mailer_reply_to_email']);
    }

    /** @return array<string, array{string}> */
    public static function emptyRefused(): array
    {
        return ['email' => ['mailer_from_email'], 'reply-to as string' => ['mailer_reply_to_email'], 'locale' => ['locale'], 'timezone' => ['default_timezone']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('emptyRefused')]
    public function testEmptyStringIsRefusedForEmailLocaleAndTimezoneAndNothingIsSaved(string $key): void
    {
        $before = file_get_contents($this->file);
        $this->expectException(SettingsException::class);
        try {
            $this->replicator($this->reader([]))->replicate(['settings' => [$key => '']], null, [], true, false, 'test', true);
        } finally {
            $this->assertSame($before, file_get_contents($this->file));
        }
    }
}
