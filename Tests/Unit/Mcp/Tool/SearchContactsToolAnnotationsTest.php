<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Mcp\Tool;

use Mautic\CoreBundle\Helper\UserHelper;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\LeadBundle\Model\LeadModel;
use MauticPlugin\MauticMcpBundle\Mcp\JsonRpcServer;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\SearchContactsTool;
use MauticPlugin\MauticMcpBundle\Mcp\PromptRegistry;
use MauticPlugin\MauticMcpBundle\Mcp\ToolRegistry;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('area:mcp')]
#[Group('risk:INFRA')]
class SearchContactsToolAnnotationsTest extends TestCase
{
    public function testRealSearchContactsToolIsAdvertisedReadOnlyInToolsList(): void
    {
        $tool   = new SearchContactsTool(
            $this->createMock(LeadModel::class),
            $this->createMock(CorePermissions::class),
            $this->createMock(UserHelper::class),
        );
        $result = (new JsonRpcServer(new ToolRegistry([$tool]), new PromptRegistry([]), '1.0.0'))
            ->handle(json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list']));

        $this->assertSame('search_contacts', $result['result']['tools'][0]['name']);
        $this->assertSame(['readOnlyHint' => true], $result['result']['tools'][0]['annotations']);
    }
}
