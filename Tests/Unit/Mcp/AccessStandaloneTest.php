<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Mcp;

use MauticPlugin\MauticMcpBundle\Mcp\Tool\ToolInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The MCP plugin works with Patches disabled: no access tool, service or controller may depend on a Patches class, and every access tool is
 * a ToolInterface in Mcp/Tool/Access (services.php tags them by interface, with no condition on Patches).
 */
#[Group('area:mcp')]
#[Group('risk:FLUXO')]
class AccessStandaloneTest extends TestCase
{
    private const ROOT = __DIR__.'/../../..';

    public function testNoAccessCodeReferencesThePatchesPlugin(): void
    {
        $offenders = [];
        foreach (['Mcp/Tool/Access', 'Service/Access', 'Controller/Api', 'Exception'] as $dir) {
            foreach (glob(self::ROOT.'/'.$dir.'/*.php') ?: [] as $file) {
                if (str_contains((string) file_get_contents($file), 'MauticPatchesBundle')) {
                    $offenders[] = $dir.'/'.basename($file);
                }
            }
        }
        $this->assertSame([], $offenders);
    }

    public function testEveryAccessToolIsRegisterableAndNamed(): void
    {
        $names = [];
        foreach (glob(self::ROOT.'/Mcp/Tool/Access/*Tool.php') ?: [] as $file) {
            $class = 'MauticPlugin\\MauticMcpBundle\\Mcp\\Tool\\Access\\'.basename($file, '.php');
            $ref   = new \ReflectionClass($class);
            if ($ref->isAbstract()) {
                continue;
            }
            $this->assertTrue($ref->implementsInterface(ToolInterface::class), $class);
            $this->assertNotSame('', preg_match("/return '(access_[a-z_]+)';/", (string) file_get_contents($file), $m) ? $m[1] : '', $class);
            $names[] = $m[1];
        }
        $this->assertCount(count(array_unique($names)), $names, 'duplicated tool name');
        foreach (['access_diff', 'access_roles_export', 'access_role_apply_definition', 'access_users_apply', 'access_roles_list', 'access_user_self', 'access_permissions_catalog'] as $must) {
            $this->assertContains($must, $names);
        }
    }

    public function testServicesRegisterToolsWithoutAPatchesCondition(): void
    {
        $services = (string) file_get_contents(self::ROOT.'/Config/services.php');
        $this->assertStringNotContainsString('Patches', $services);
        $this->assertStringContainsString('instanceof(ToolInterface::class)', $services);
    }
}
