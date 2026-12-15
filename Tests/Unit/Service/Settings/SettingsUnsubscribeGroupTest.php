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
 * settings-unsubscribe-group: the unsubscribe group (show_contact_preferences + what the page shows) is opt-in on export,
 * exported by group name, and applied (bool-validated) to local.php through the real reader, writer and replicator.
 */
#[Group('area:mcp')]
#[Group('risk:CRITICO')]
class SettingsUnsubscribeGroupTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir().'/settings-unsubscribe-group-'.getmypid().'-local.php';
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

    private const KEYS = ['show_contact_preferences', 'show_contact_frequency', 'show_contact_pause_dates', 'show_contact_preferred_channels', 'show_contact_categories', 'show_contact_segments'];

    public function testDefaultBundleNeverIncludesUnsubscribeKeys(): void
    {
        $settings = $this->reader([])->export(null)['settings'];

        foreach (self::KEYS as $key) {
            $this->assertArrayNotHasKey($key, $settings, $key);
        }
    }

    public function testGroupExportReturnsBooleansAndRoundTripChangesTargetLocalPhp(): void
    {
        $source = $this->reader(array_fill_keys(self::KEYS, true));
        $payload = $source->export(['unsubscribe']);
        $this->assertSame(self::KEYS, array_keys($payload['settings']));
        foreach ($payload['settings'] as $key => $value) {
            $this->assertTrue($value, $key);
        }

        $target = $this->reader(array_fill_keys(self::KEYS, false));
        $result = $this->replicator($target)->replicate($payload, ['unsubscribe'], [], true, false, 'test', true);

        $this->assertTrue($result['saved']);
        $saved = $this->saved();
        foreach (self::KEYS as $key) {
            $this->assertTrue($saved[$key], $key);
        }
    }

    public function testNonBooleanValueIsRefusedAndNothingIsSaved(): void
    {
        $before = file_get_contents($this->file);
        $this->expectException(SettingsException::class);
        try {
            $this->replicator($this->reader([]))->replicate(['settings' => ['show_contact_preferences' => 'yes']], null, [], true, false, 'test', true);
        } finally {
            $this->assertSame($before, file_get_contents($this->file));
        }
    }
}
