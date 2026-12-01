<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\EventListener;

use Mautic\CoreBundle\CoreEvents;
use Mautic\CoreBundle\Event\CustomContentEvent;
use Mautic\CoreBundle\Helper\CoreParametersHelper;
use MauticPlugin\MauticMcpBundle\EventListener\ApiClientFormAlertSubscriber;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('area:mcp')]
#[Group('risk:UI')]
class ApiClientFormAlertSubscriberTest extends TestCase
{
    private function content(string $context, string $siteUrl, ?Request $request = null): string
    {
        $params = $this->createMock(CoreParametersHelper::class);
        $params->method('get')->with('site_url')->willReturn($siteUrl);
        $stack = new RequestStack();
        if ($request) {
            $stack->push($request);
        }
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(fn (string $key) => 'T:'.$key);

        $event = new CustomContentEvent('some_view', $context);
        (new ApiClientFormAlertSubscriber($params, $stack, $translator))->injectViewCustomContent($event);

        return implode('', $event->getContent());
    }

    public function testSubscribesToCustomContentEvent(): void
    {
        $this->assertArrayHasKey(CoreEvents::VIEW_INJECT_CUSTOM_CONTENT, ApiClientFormAlertSubscriber::getSubscribedEvents());
    }

    public function testAlertCarriesTheExactTokenUrlAndMcpEndpointOfTheSite(): void
    {
        $html = $this->content('page.header.left', 'https://mautic.example.com/');

        $this->assertStringContainsString('"tokenUrl":"https://mautic.example.com/oauth/v2/token"', $html);
        $this->assertStringContainsString('"mcpUrl":"https://mautic.example.com/api/mcp"', $html);
        $this->assertStringContainsString('mauticMcpApiClientAlertApi.install(mQuery,', $html);
        $this->assertStringContainsString('T:mautic.mcp.api_client.alert.title', $html);
    }

    public function testWithoutSiteUrlTheCurrentRequestHostAndBasePathAreUsed(): void
    {
        $request = Request::create('https://host.example.org/sub/s/config/edit', 'GET', [], [], [], ['SCRIPT_NAME' => '/sub/index.php', 'SCRIPT_FILENAME' => '/var/www/sub/index.php']);
        $html    = $this->content('page.header.left', '  ', $request);

        $this->assertStringContainsString('"tokenUrl":"https://host.example.org/sub/oauth/v2/token"', $html);
    }

    public function testOtherContextsGetNothing(): void
    {
        $this->assertSame('', $this->content('tabs', 'https://mautic.example.com'));
    }
}
