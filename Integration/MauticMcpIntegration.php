<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Integration;

use Mautic\PluginBundle\Entity\Integration;
use Mautic\PluginBundle\Integration\AbstractIntegration;
use MauticPlugin\MauticMcpBundle\Service\Changelog;

/**
 * Gives the plugin its tile on Settings > Plugins and a settings modal with no keys and no features: the modal exists to show the
 * "Sobre" tab and the change log (CHANGELOG.md) in tabs of their own (EventListener/PluginSettingsTabsSubscriber.php). The plugin has
 * no actions yet, so a new integration is born on, and its tile is colored.
 * The tile's icon is Assets/img/mauticmcp.png (core looks for <integration name in lower case>.png, not for icon.png).
 */
class MauticMcpIntegration extends AbstractIntegration
{
    public const NAME = 'MauticMcp';

    public const ICON = 'plugins/MauticMcpBundle/Assets/img/mauticmcp.png';

    public function getName(): string
    {
        return self::NAME;
    }

    public function getDisplayName(): string
    {
        return 'Mautic MCP';
    }

    /**
     * Core builds the row of a new integration (no id yet) and hands it here before saving it, unpublished. It is published here.
     */
    public function setIntegrationSettings(Integration $settings): void
    {
        if (null === $settings->getId()) {
            $settings->setIsPublished(true);
        }

        parent::setIntegrationSettings($settings);
    }

    /**
     * The installed version, read from Config/config.php (the same 'version' core stores on the plugin), never hardcoded.
     */
    public function getVersion(): string
    {
        return (string) (require __DIR__.'/../Config/config.php')['version'];
    }

    public function getAuthenticationType(): string
    {
        return 'none';
    }

    /**
     * The About block and the change log under the fields of the first tab (core draws the 'custom' note there).
     * Core asks for the other sections too, and wants its own [text, type] pair for them.
     *
     * @return array<int|string, mixed>
     */
    public function getFormNotes($section)
    {
        if ('custom' !== $section) {
            return parent::getFormNotes($section);
        }

        return [
            'custom'     => true,
            'template'   => '@MauticMcp/Integration/_settings_tabs.html.twig',
            'parameters' => ['days' => Changelog::days(), 'icon' => self::ICON, 'name' => $this->getDisplayName(), 'version' => $this->getVersion()],
        ];
    }
}
