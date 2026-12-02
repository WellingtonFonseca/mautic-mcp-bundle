<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle;

use Doctrine\DBAL\Schema\Schema;
use Mautic\CoreBundle\Factory\MauticFactory;
use Mautic\IntegrationsBundle\Bundle\AbstractPluginBundle;
use Mautic\PluginBundle\Entity\Plugin;

class MauticMcpBundle extends AbstractPluginBundle
{
    /**
     * The bundle has no entities and AbstractPluginBundle migrates only on update: a fresh install runs the migrations too (mcp_confirmations).
     *
     * @param array<mixed>|null $metadata
     */
    public static function onPluginInstall(Plugin $plugin, MauticFactory $factory, $metadata = null, $installedSchema = null): void
    {
        parent::onPluginInstall($plugin, $factory, $metadata, $installedSchema);
        self::onPluginUpdate($plugin, $factory, $metadata, $installedSchema instanceof Schema ? $installedSchema : null);
    }
}
