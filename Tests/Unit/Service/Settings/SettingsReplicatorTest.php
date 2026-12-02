<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Service\Settings;

use Mautic\CoreBundle\Helper\UserHelper;
use Mautic\UserBundle\Entity\User;
use MauticPlugin\MauticMcpBundle\Controller\Api\SettingsApiController;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Settings\SettingsApplyTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Settings\SettingsDiffTool;
use MauticPlugin\MauticMcpBundle\Service\Settings\SettingsCatalog;
use MauticPlugin\MauticMcpBundle\Service\Confirmation\ConfirmationService;
use MauticPlugin\MauticMcpBundle\Service\Settings\SettingsReader;
use MauticPlugin\MauticMcpBundle\Service\Settings\SettingsReplicator;
use MauticPlugin\MauticMcpBundle\Service\Settings\SettingsWriter;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Replication (settings diff / apply): keys=[] is a 400 that writes nothing, keys omitted means every key of the payload,
 * through the service, the two MCP tools and the two REST endpoints.
 */
#[Group('area:mcp')]
#[Group('risk:CRITICO')]
class SettingsReplicatorTest extends TestCase
{
    private const EMPTY_KEYS = 'keys is empty; omit it to apply every key';

    /** @var SettingsWriter&MockObject */
    private SettingsWriter $writer;

    private function replicator(): SettingsReplicator
    {
        $this->writer = $this->createMock(SettingsWriter::class);
        $this->writer->method('plan')->willReturnCallback(static fn (string $k, array $v): array => ['before' => [], 'after' => array_values($v), 'warnings' => []]);
        $this->writer->method('diff')->willReturn(['added' => [], 'removed' => []]);

        return new SettingsReplicator(new SettingsCatalog(), $this->writer);
    }

    private function payload(): array
    {
        return ['format' => SettingsReader::FORMAT, 'settings' => ['contact_columns' => ['name', 'email'], 'not_a_setting' => ['x']]];
    }

    private function userHelper(bool $admin = true): UserHelper
    {
        $user = $this->createMock(User::class);
        $user->method('isAdmin')->willReturn($admin);
        $helper = $this->createMock(UserHelper::class);
        $helper->method('getUser')->willReturn($user);

        return $helper;
    }

    private function controller(SettingsReplicator $replicator): SettingsApiController
    {
        $confirmations = $this->createMock(ConfirmationService::class);
        $confirmations->method('withKey')->willReturnArgument(0);

        return new class($this->createMock(SettingsReader::class), $this->createMock(SettingsWriter::class), $replicator, $confirmations) extends SettingsApiController {
            protected function getUser(): ?\Symfony\Component\Security\Core\User\UserInterface
            {
                return new class extends User {
                    public function __construct()
                    {
                    }

                    public function isAdmin(): bool
                    {
                        return true;
                    }
                };
            }
        };
    }

    private function post(array $body): Request
    {
        return new Request([], [], [], [], [], [], (string) json_encode($body));
    }

    public function testEmptyKeysIsRejectedAndNothingIsPlannedOrWritten(): void
    {
        $r = $this->replicator();
        $this->writer->expects($this->never())->method('plan');
        $this->writer->expects($this->never())->method('saveAll');

        foreach ([true, false] as $write) {
            try {
                $r->replicate($this->payload(), [], [], false, false, '', $write);
                $this->fail('keys=[] must be rejected');
            } catch (\MauticPlugin\MauticMcpBundle\Exception\SettingsException $e) {
                $this->assertSame(400, $e->getStatus());
                $this->assertSame(self::EMPTY_KEYS, $e->getMessage());
            }
        }
    }

    public function testKeysOmittedReplicatesEveryAllowlistedKeyOfThePayloadAndSkipsTheRest(): void
    {
        $r = $this->replicator();
        $this->writer->expects($this->once())->method('saveAll')->willReturn(['contact_columns']);

        $out = $r->replicate($this->payload(), null, [], false, false, 'src', true);

        $this->assertSame(['contact_columns'], array_column($out['results'], 'key'));
        $this->assertSame([['key' => 'not_a_setting', 'reason' => 'not in the allowlist']], $out['skipped']);
        $this->assertTrue($out['saved']);
    }

    public function testDiffDoesNotWrite(): void
    {
        $r = $this->replicator();
        $this->writer->expects($this->never())->method('saveAll');
        $this->writer->expects($this->never())->method('assertWritable');

        $out = $r->replicate($this->payload(), null, [], false, true, '', false);

        $this->assertTrue($out['dryRun']);
        $this->assertFalse($out['saved']);
        $this->assertTrue($out['results'][0]['changed']);
    }

    public function testToolsRejectEmptyKeysWithoutWriting(): void
    {
        $r = $this->replicator();
        $this->writer->expects($this->never())->method('saveAll');
        $tools = ['settings_diff' => new SettingsDiffTool($this->userHelper(), $r), 'settings_apply' => new SettingsApplyTool($this->userHelper(), $this->writer, $r)];

        foreach ($tools as $name => $tool) {
            $this->assertSame($name, $tool->name());
            $res = $tool->call(['settings' => $this->payload(), 'keys' => []] + ('settings_apply' === $name ? ['dryRun' => false] : []));
            $this->assertTrue($res['isError'], $name);
            $this->assertSame(self::EMPTY_KEYS, $res['content'][0]['text'], $name);
        }
    }

    public function testToolsWithKeysOmittedUseEveryPayloadKey(): void
    {
        $r = $this->replicator();
        foreach ([new SettingsDiffTool($this->userHelper(), $r), new SettingsApplyTool($this->userHelper(), $this->writer, $r)] as $tool) {
            $res = $tool->call(['settings' => $this->payload()]);
            $this->assertFalse($res['isError'], $tool->name());
            $this->assertSame(['contact_columns'], array_column($res['structuredContent']['results'], 'key'), $tool->name());
        }
    }

    public function testToolsAreAdminOnly(): void
    {
        $r = $this->replicator();
        $this->writer->expects($this->never())->method('plan');

        $res = (new SettingsApplyTool($this->userHelper(false), $this->writer, $r))->call(['settings' => $this->payload(), 'dryRun' => false]);

        $this->assertTrue($res['isError']);
    }

    public function testApiEmptyKeysIs400AndNothingIsWritten(): void
    {
        $r = $this->replicator();
        $this->writer->expects($this->never())->method('saveAll');
        $c = $this->controller($r);

        foreach ([$c->diffAction($this->post(['settings' => $this->payload(), 'keys' => []])), $c->applyAction($this->post(['settings' => $this->payload(), 'keys' => [], 'dryRun' => false]))] as $resp) {
            $this->assertSame(400, $resp->getStatusCode());
            $this->assertSame(self::EMPTY_KEYS, json_decode((string) $resp->getContent(), true)['errors'][0]['message']);
        }
    }

    public function testApiKeysOmittedUsesEveryPayloadKeyAndApplyDefaultsToDryRun(): void
    {
        $r = $this->replicator();
        $this->writer->expects($this->never())->method('saveAll');
        $c = $this->controller($r);

        foreach ([$c->diffAction($this->post(['settings' => $this->payload()])), $c->applyAction($this->post(['settings' => $this->payload()]))] as $resp) {
            $this->assertSame(200, $resp->getStatusCode());
            $body = json_decode((string) $resp->getContent(), true);
            $this->assertSame(['contact_columns'], array_column($body['results'], 'key'));
            $this->assertTrue($body['dryRun']);
        }
    }
}
