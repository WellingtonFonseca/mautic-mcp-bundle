<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Mcp\Tool;

use Mautic\CoreBundle\Helper\UserHelper;
use Mautic\UserBundle\Entity\User;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\ConfirmationsListTool;
use MauticPlugin\MauticMcpBundle\Service\Confirmation\ConfirmationLister;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('area:mcp')]
#[Group('risk:DADOS')]
class ConfirmationsListToolTest extends TestCase
{
    private function user(?int $id): ?User
    {
        if (null === $id) {
            return null;
        }
        $u = $this->createMock(User::class);
        $u->method('getId')->willReturn($id);

        return $u;
    }

    public function testAlwaysScopedToCallerEvenWhenAdmin(): void
    {
        $lister = $this->createMock(ConfirmationLister::class);
        $lister->expects($this->once())->method('listWithLookup')
            ->with(9, 'abc', 2, 10, 9, false)->willReturn(['items' => [], 'total' => 0, 'page' => 2, 'limit' => 10]);
        $helper = $this->createMock(UserHelper::class);
        $helper->method('getUser')->willReturn($this->user(9));

        $result = (new ConfirmationsListTool($helper, $lister))->call(['key' => 'abc', 'page' => 2, 'limit' => 10]);

        $this->assertFalse($result['isError']);
        $this->assertSame(0, $result['structuredContent']['total']);
    }

    public function testUnauthenticatedAndUnknownArgsAreErrors(): void
    {
        $lister = $this->createMock(ConfirmationLister::class);
        $lister->expects($this->never())->method('listWithLookup');
        $helper = $this->createMock(UserHelper::class);
        $helper->method('getUser')->willReturn($this->user(null));
        $tool = new ConfirmationsListTool($helper, $lister);

        $this->assertTrue($tool->call([])['isError']);
        $this->assertTrue($tool->call(['user' => 3])['isError'], 'no user argument: cannot list another user');
    }
}
