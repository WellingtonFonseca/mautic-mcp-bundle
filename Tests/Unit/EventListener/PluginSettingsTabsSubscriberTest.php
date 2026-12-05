<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\EventListener;

use Mautic\CoreBundle\CoreEvents;
use Mautic\CoreBundle\Event\CustomContentEvent;
use MauticPlugin\MauticMcpBundle\EventListener\PluginSettingsTabsSubscriber;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('area:plugin-settings')]
#[Group('risk:UI')]
#[Group('risk:FLUXO')]
class PluginSettingsTabsSubscriberTest extends TestCase
{
    private function content(string $context = 'page.header.left'): string
    {
        $event = new CustomContentEvent('some_view', $context);
        (new PluginSettingsTabsSubscriber())->injectViewCustomContent($event);

        return implode('', $event->getContent());
    }

    public function testSubscribesToCustomContentEvent(): void
    {
        $this->assertSame([CoreEvents::VIEW_INJECT_CUSTOM_CONTENT => 'injectViewCustomContent'], PluginSettingsTabsSubscriber::getSubscribedEvents());
    }

    public function testInjectsTheStyleAndBothScriptsOnPageHeaderLeftOnly(): void
    {
        $content = $this->content();

        $this->assertStringContainsString('mauticMcpAboutTabApi.install(mQuery,Mautic);', $content);
        $this->assertStringEndsWith('mauticMcpChangelogTabApi.install(mQuery,Mautic);</script>', $content);
        $this->assertSame('', $this->content('something.else'));
    }

    public function testTheStyleIsClosedBeforeTheScriptsAndEachScriptEndsBeforeItsInstallCall(): void
    {
        $content = $this->content();

        // a missing tag or ";" would turn the scripts into text of the style, or glue a script to the next statement
        $this->assertStringContainsString('</style><script>', $content);
        $this->assertSame(1, substr_count($content, '<script>'));
        $this->assertStringEndsWith('</script>', $content);
        $this->assertStringContainsString(';mauticMcpAboutTabApi.install(mQuery,Mautic);', $content);
        $this->assertStringContainsString(';mauticMcpChangelogTabApi.install(mQuery,Mautic);', $content);
    }

    public function testTheScriptsDefineTheCallbacksTheTemplatesName(): void
    {
        $content = $this->content();
        $views   = __DIR__.'/../../../Resources/views/Integration/';

        $this->assertStringContainsString('Mautic.mcpAboutTab', $content);
        $this->assertStringContainsString('data-onload-callback="mcpAboutTab"', file_get_contents($views.'_about.html.twig'));
        $this->assertStringContainsString('Mautic.mcpChangelogTab', $content);
        $this->assertStringContainsString('data-onload-callback="mcpChangelogTab"', file_get_contents($views.'_changelog.html.twig'));
    }
}
