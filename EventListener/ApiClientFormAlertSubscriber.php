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
            $siteUrl = (string) $this->requestStack->getCurrentRequest()?->getSchemeAndHttpHost();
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
            // inline: title and items side by side, wrapping only when the line is full (core's alert would stack them)
            '<style>.mcp-api-client-alert{display:flex;flex-wrap:wrap;align-items:center;gap:6px 20px;margin:15px 15px 0}'
            .'.mcp-api-client-alert__item{white-space:nowrap}.mcp-api-client-alert code{white-space:normal;word-break:break-all}'
            .'.mcp-api-client-alert .btn{margin-left:4px}</style>'
            .'<script>'.$script.';mauticMcpApiClientAlertApi.install(mQuery,'.json_encode($options, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).');</script>'
        );
    }
}
