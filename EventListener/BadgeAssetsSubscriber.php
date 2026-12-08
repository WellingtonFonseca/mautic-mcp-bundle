<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\EventListener;

use Mautic\CoreBundle\CoreEvents;
use Mautic\CoreBundle\Event\CustomContentEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * version, so the browser keeps them.
 */
class BadgeAssetsSubscriber implements EventSubscriberInterface
{
    public const CSS = 'Assets/css/badges.css';

    public static function getSubscribedEvents(): array
    {
        return [
            CoreEvents::VIEW_INJECT_CUSTOM_CONTENT => 'injectViewCustomContent',
        ];
    }

    public function injectViewCustomContent(CustomContentEvent $customContentEvent): void
    {
        if ('page.header.left' !== $customContentEvent->getContext()) {
            return;
        }

        $customContentEvent->addContent(self::html());
    }

    public static function html(): string
    {
        return '<link rel="stylesheet" href="'.self::url(self::CSS).'">';
    }

    private static function url(string $path): string
    {
        $mtime = @filemtime(dirname(__DIR__).'/'.$path);

        return '/plugins/MauticMcpBundle/'.$path.'?v='.(false !== $mtime ? $mtime : time());
    }
}
