<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\EventListener;

use Mautic\CoreBundle\CoreEvents;
use Mautic\CoreBundle\Event\CustomContentEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * The script of the "Chaves de confirmação" screen (Assets/js/confirmations.js) on every admin page ('page.header.left'), with a filemtime() version.
 */
class ConfirmationAssetsSubscriber implements EventSubscriberInterface
{
    private const JS = 'Assets/js/confirmations.js';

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

        $mtime = @filemtime(dirname(__DIR__).'/'.self::JS);

        $customContentEvent->addContent('<script src="/plugins/MauticMcpBundle/'.self::JS.'?v='.(false !== $mtime ? $mtime : time()).'"></script>');
    }
}
