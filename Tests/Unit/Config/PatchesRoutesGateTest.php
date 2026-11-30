<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Config;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * /api/segments/{id}/rebuild and /api/plugins-installed exist in both the MCP and the Patches plugin until Patches drops its copy: with
 * Patches' controller present the MCP copies must not be registered (no duplicate route), without it they must be.
 */
#[Group('area:segment')]
#[Group('risk:CRITICO')]
class PatchesRoutesGateTest extends TestCase
{
    public function testMcpRoutesAreRegisteredOnlyWithoutThePatchesCopy(): void
    {
        $api  = (require __DIR__.'/../../../Config/config.php')['routes']['api'];
        $with = class_exists('MauticPlugin\\MauticPatchesBundle\\Controller\\Api\\SegmentRebuildApiController');

        if ($with) {
            $this->assertArrayNotHasKey('mautic_mcp_api_segment_rebuild', $api);
            $this->assertArrayNotHasKey('mautic_mcp_api_plugins_installed', $api);

            return;
        }

        $this->assertSame('/segments/{id}/rebuild', $api['mautic_mcp_api_segment_rebuild']['path']);
        $this->assertSame('POST', $api['mautic_mcp_api_segment_rebuild']['method']);
        $this->assertSame(['id' => '\\d+'], $api['mautic_mcp_api_segment_rebuild']['requirements']);
        $this->assertSame('/plugins-installed', $api['mautic_mcp_api_plugins_installed']['path']);
        $this->assertSame('GET', $api['mautic_mcp_api_plugins_installed']['method']);
        $this->assertArrayHasKey('mautic_mcp_endpoint', $api);
    }
}
