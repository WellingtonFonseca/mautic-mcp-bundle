<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\EventListener;

use Mautic\CoreBundle\CoreEvents;
use Mautic\CoreBundle\Event\CustomContentEvent;
use Mautic\CoreBundle\Helper\CoreParametersHelper;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * An info alert under the fields of the OAuth2 credential form (Settings > API Credentials > new/edit) with the exact token URL and MCP
 * endpoint of this instance. Core's form template has no slot to add to, and the form is loaded by ajax, so Resources/js/api-client-alert.js
 * adds the alert whenever that form is on the page. Injected with CoreEvents::VIEW_INJECT_CUSTOM_CONTENT on 'page.header.left', as classes
 * of core only, so both themes work.
 */
class ApiClientFormAlertSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private CoreParametersHelper $coreParametersHelper,
        private RequestStack $requestStack,
        private TranslatorInterface $translator,
    ) {
    }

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

        $script = file_get_contents(__DIR__.'/../Resources/js/api-client-alert.js');
        if (false === $script) {
            return;
        }

        $siteUrl = trim((string) $this->coreParametersHelper->get('site_url'));
        if ('' === $siteUrl) {
            $request = $this->requestStack->getCurrentRequest();
            $siteUrl = (string) $request?->getSchemeAndHttpHost().(string) $request?->getBasePath();
        }
        $siteUrl = rtrim($siteUrl, '/');

        $options = [
            'title'      => $this->translator->trans('mautic.mcp.api_client.alert.title'),
            'tokenLabel' => $this->translator->trans('mautic.mcp.api_client.alert.token_url'),
            'tokenUrl'   => $siteUrl.'/oauth/v2/token',
            'mcpLabel'   => $this->translator->trans('mautic.mcp.api_client.alert.mcp_endpoint'),
            'mcpUrl'     => $siteUrl.'/api/mcp',
            'grantType'  => $this->translator->trans('mautic.mcp.api_client.alert.grant_type'),
            'copy'       => $this->translator->trans('mautic.mcp.api_client.alert.copy'),
            'copied'     => $this->translator->trans('mautic.mcp.api_client.alert.copied'),
        ];

        $customContentEvent->addContent(
            // the notice component: core's info alert design (its theme tokens, 5px left bar, remixicon info icon), kept here so the plugin
            // controls the layout: icon, title and message side by side, all at the top; only the message lines are stacked
            '<style>.mcp-notice{display:flex;align-items:flex-start;gap:12px;position:relative;overflow:hidden;margin:15px 15px 0;padding:15px 15px 15px 20px;'
            .'color:var(--text-primary);background-color:var(--notification-background-info);border-radius:var(--border-radius-sm)}'
            .'.mcp-notice:after{content:"";position:absolute;left:0;top:0;width:5px;height:100%;background-color:var(--support-info)}'
            .'.mcp-notice:before{content:"\\F448";flex:none;font-family:"remixicon";font-size:22px;line-height:1;color:var(--support-info)}'
            .'.mcp-notice__title{flex:none;font-weight:600;line-height:22px;white-space:nowrap}.mcp-notice__message{flex:1 1 0;min-width:0}'
            .'.mcp-notice__line{line-height:22px}.mcp-notice code{word-break:break-all}.mcp-notice .btn{margin-left:4px}</style>'
            .'<script>'.$script.';mauticMcpApiClientAlertApi.install(mQuery,'.json_encode($options, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).');</script>'
        );
    }
}
