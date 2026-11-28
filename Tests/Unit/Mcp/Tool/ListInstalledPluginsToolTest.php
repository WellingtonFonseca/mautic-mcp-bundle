<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Mcp\Tool;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Mautic\CoreBundle\Helper\AppVersion;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\PluginBundle\Entity\Integration;
use Mautic\PluginBundle\Entity\Plugin;
use MauticPlugin\MauticMcpBundle\Mcp\JsonRpcServer;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\ListInstalledPluginsTool;
use MauticPlugin\MauticMcpBundle\Mcp\PromptRegistry;
use MauticPlugin\MauticMcpBundle\Mcp\ToolRegistry;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('area:mcp')]
#[Group('risk:INFRA')]
class ListInstalledPluginsToolTest extends TestCase
{
    public function testToolsListAdvertisesItReadOnly(): void
    {
        $result = $this->server($this->tool([], true))->handle(json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list']));

        $this->assertSame('list_installed_plugins', $result['result']['tools'][0]['name']);
        $this->assertSame(['readOnlyHint' => true], $result['result']['tools'][0]['annotations']);
    }

    public function testToolsCallReturnsMauticVersionAndAllPluginsWithVersions(): void
    {
        $plugins = [
            $this->plugin('MauticPatches', 'MauticPatchesBundle', '1.4.2', false, [true]),
            $this->plugin('CustomObjects', 'CustomObjectsBundle', '2.0.1', false, [false, true]),
            $this->plugin('MauticMcp', 'MauticMcpBundle', '0.3.0', false, [true]),
            $this->plugin('N8nDispatch', 'N8nDispatchBundle', null, true, []),
        ];

        $result = $this->call($this->tool($plugins, true));

        $this->assertFalse($result['isError']);
        $this->assertSame('5.2.1', $result['structuredContent']['mauticVersion']);
        $byName = array_column($result['structuredContent']['plugins'], null, 'name');
        $this->assertSame(['MauticPatches', 'CustomObjects', 'MauticMcp', 'N8nDispatch'], array_keys($byName));
        $this->assertSame(
            ['name' => 'MauticPatches', 'bundle' => 'MauticPatchesBundle', 'version' => '1.4.2', 'isMissing' => false, 'published' => true],
            $byName['MauticPatches']
        );
        $this->assertSame('2.0.1', $byName['CustomObjects']['version']);
        $this->assertTrue($byName['CustomObjects']['published'], 'one published integration is enough');
        $this->assertSame('0.3.0', $byName['MauticMcp']['version']);
        $this->assertNull($byName['N8nDispatch']['version']);
        $this->assertTrue($byName['N8nDispatch']['isMissing']);
        $this->assertFalse($byName['N8nDispatch']['published'], 'no integrations means not published');
        $this->assertSame($result['structuredContent'], json_decode($result['content'][0]['text'], true));
    }

    public function testPluginWithOnlyUnpublishedIntegrationsIsNotPublished(): void
    {
        $result = $this->call($this->tool([$this->plugin('MauticPatches', 'MauticPatchesBundle', '1.0.0', false, [false, false])], true));

        $this->assertFalse($result['structuredContent']['plugins'][0]['published']);
    }

    public function testWithoutPluginsManagePermissionReturnsErrorAndNeverQueriesPlugins(): void
    {
        $permissions = $this->createMock(CorePermissions::class);
        $permissions->expects($this->once())->method('isGranted')->with('plugin:plugins:manage')->willReturn(false);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->never())->method('getRepository');
        $tool = new ListInstalledPluginsTool($em, $permissions, $this->createMock(AppVersion::class));

        $result = $this->call($tool);

        $this->assertTrue($result['isError']);
        $this->assertStringContainsString('permission', $result['content'][0]['text']);
        $this->assertArrayNotHasKey('structuredContent', $result);
    }

    public function testPermissionDeniedThroughJsonRpcIsReportedAsToolError(): void
    {
        $permissions = $this->createMock(CorePermissions::class);
        $permissions->method('isGranted')->willReturn(false);
        $tool = new ListInstalledPluginsTool($this->createMock(EntityManagerInterface::class), $permissions, $this->createMock(AppVersion::class));

        $result = $this->call($tool);

        $this->assertTrue($result['isError']);
    }

    private function call(ListInstalledPluginsTool $tool): array
    {
        $response = $this->server($tool)->handle(json_encode([
            'jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call',
            'params'  => ['name' => 'list_installed_plugins', 'arguments' => new \stdClass()],
        ]));

        return $response['result'];
    }

    private function server(ListInstalledPluginsTool $tool): JsonRpcServer
    {
        return new JsonRpcServer(new ToolRegistry([$tool]), new PromptRegistry([]), '1.0.0');
    }

    /**
     * @param Plugin[] $plugins
     */
    private function tool(array $plugins, bool $granted): ListInstalledPluginsTool
    {
        $repo = $this->createMock(EntityRepository::class);
        $repo->method('findBy')->with([], ['name' => 'ASC'])->willReturn($plugins);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->with(Plugin::class)->willReturn($repo);
        $permissions = $this->createMock(CorePermissions::class);
        $permissions->method('isGranted')->with('plugin:plugins:manage')->willReturn($granted);
        $appVersion = $this->createMock(AppVersion::class);
        $appVersion->method('getVersion')->willReturn('5.2.1');

        return new ListInstalledPluginsTool($em, $permissions, $appVersion);
    }

    /**
     * @param bool[] $integrationsPublished
     */
    private function plugin(string $name, string $bundle, ?string $version, bool $missing, array $integrationsPublished): Plugin
    {
        $plugin = new Plugin();
        $plugin->setName($name);
        $plugin->setBundle($bundle);
        $plugin->setVersion($version);
        $plugin->setIsMissing($missing);
        foreach ($integrationsPublished as $published) {
            $integration = new Integration();
            $integration->setIsPublished($published);
            $plugin->getIntegrations()->add($integration);
        }

        return $plugin;
    }
}
