<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Mcp;

use Doctrine\ORM\AbstractQuery;
use Doctrine\ORM\EntityManagerInterface;
use Mautic\CoreBundle\Helper\CoreParametersHelper;
use Mautic\CoreBundle\Helper\UserHelper;
use Mautic\LeadBundle\Services\ContactColumnsDictionary;
use Mautic\UserBundle\Entity\User;
use MauticPlugin\MauticMcpBundle\Mcp\JsonRpcServer;
use MauticPlugin\MauticMcpBundle\Mcp\PromptRegistry;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Settings\SettingsContactColumnsGetTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Settings\SettingsExportTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Settings\CampaignsPrefixesGetTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Settings\SegmentsPrefixesGetTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Settings\SettingsPrefixesGetTool;
use MauticPlugin\MauticMcpBundle\Mcp\ToolRegistry;
use MauticPlugin\MauticMcpBundle\Service\Settings\SettingsCatalog;
use MauticPlugin\MauticMcpBundle\Service\Settings\SettingsReader;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The settings read tools through /api/mcp (JSON-RPC): tools/list shows the 3 tools with a strict (OpenAI) schema, tools/call works
 * with the nulls a strict client sends for optional arguments.
 */
#[Group('area:mcp')]
#[Group('risk:CRITICO')]
class SettingsToolsJsonRpcTest extends TestCase
{
    private function server(bool $admin = true): JsonRpcServer
    {
        $user = $this->createMock(User::class);
        $user->method('isAdmin')->willReturn($admin);
        $helper = $this->createMock(UserHelper::class);
        $helper->method('getUser')->willReturn($user);
        $params = $this->createMock(CoreParametersHelper::class);
        $params->method('get')->willReturnCallback(static fn (string $k, $d = null) => SettingsCatalog::CONTACT_COLUMNS === $k ? ['name', 'email'] : ($d ?? []));
        $dict = $this->createMock(ContactColumnsDictionary::class);
        $dict->method('getFields')->willReturn(['name' => 'Name', 'email' => 'Email']);
        $query = $this->createMock(AbstractQuery::class);
        $query->method('getArrayResult')->willReturn([]);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('createQuery')->willReturn($query);
        $reader = new SettingsReader(new SettingsCatalog(), $params, $dict, $em);

        return new JsonRpcServer(new ToolRegistry([
            new SettingsContactColumnsGetTool($helper, $reader),
            new SettingsPrefixesGetTool($helper, $reader),
            new CampaignsPrefixesGetTool($helper, $reader),
            new SegmentsPrefixesGetTool($helper, $reader),
            new SettingsExportTool($helper, $reader),
        ]), new PromptRegistry([]), '1.0.0');
    }

    private function rpc(JsonRpcServer $s, string $method, array $params = []): array
    {
        return $s->handle((string) json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params]))['result'];
    }

    private function call(JsonRpcServer $s, string $tool, array $args): array
    {
        return $this->rpc($s, 'tools/call', ['name' => $tool, 'arguments' => $args]);
    }

    public function testToolsListShowsTheFiveToolsWithStrictSchemaAndReadOnlyHint(): void
    {
        $tools = array_column($this->rpc($this->server(), 'tools/list')['tools'], null, 'name');

        $this->assertSame(['campaigns_prefixes_get', 'segments_prefixes_get', 'settings_contact_columns_get', 'settings_export', 'settings_prefixes_get'], $this->sorted(array_keys($tools)));
        foreach ($tools as $name => $t) {
            $schema = $t['inputSchema'];
            $this->assertSame('object', $schema['type'], $name);
            $this->assertFalse($schema['additionalProperties'], $name);
            $this->assertEqualsCanonicalizing(array_keys((array) $schema['properties']), $schema['required'] ?? [], $name.': every property is required (strict)');
            $this->assertTrue($t['annotations']['readOnlyHint'], $name);
        }
        $this->assertEqualsCanonicalizing(['campaign', 'segment', null], $tools['settings_prefixes_get']['inputSchema']['properties']['kind']['enum']);
        $this->assertArrayHasKey('keys', $tools['settings_export']['inputSchema']['properties']);
    }

    /** @param string[] $a */
    private function sorted(array $a): array
    {
        sort($a);

        return $a;
    }

    public function testToolsCallAcceptsNullsForOptionalArguments(): void
    {
        $s = $this->server();

        $cols = $this->call($s, 'settings_contact_columns_get', []);
        $this->assertFalse($cols['isError']);
        $this->assertSame(['name', 'email'], array_column($cols['structuredContent']['columns'], 'alias'));

        $export = $this->call($s, 'settings_export', ['keys' => null]);
        $this->assertFalse($export['isError']);
        $this->assertSame(['name', 'email'], $export['structuredContent']['settings']['contact_columns']);

        $none = $this->call($s, 'settings_export', ['keys' => ['contact_columns']]);
        $this->assertSame(['contact_columns'], array_keys($none['structuredContent']['settings']));
    }

    public function testToolsCallFailurePathsComeBackAsIsError(): void
    {
        $s = $this->server();

        foreach (['campaigns_prefixes_get', 'segments_prefixes_get'] as $short) {
            $this->assertTrue($this->call($s, $short, ['kind' => 'segment'])['isError'], $short);
            $this->assertSame($this->call($s, 'settings_prefixes_get', ['kind' => explode('s_', $short)[0]]), $this->call($s, $short, []), $short);
        }

        $kind = $this->call($s, 'settings_prefixes_get', ['kind' => 'bad']);
        $this->assertTrue($kind['isError']);

        $unknown = $this->call($s, 'settings_export', ['keys' => ['mailer_dsn']]);
        $this->assertTrue($unknown['isError']);
        $this->assertStringContainsString('Not in the allowlist: mailer_dsn', $unknown['content'][0]['text']);

        $denied = $this->call($this->server(false), 'settings_export', ['keys' => ['contact_columns']]);
        $this->assertTrue($denied['isError']);
        $this->assertSame('Only an admin can read the settings.', $denied['content'][0]['text']);
    }
}
