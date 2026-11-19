<?php

declare(strict_types=1);

use Mautic\CoreBundle\DependencyInjection\MauticCoreExtension;
use MauticPlugin\MauticMcpBundle\Mcp\JsonRpcServer;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\ToolInterface;
use MauticPlugin\MauticMcpBundle\Mcp\ToolRegistry;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

return function (ContainerConfigurator $configurator): void {
    $services = $configurator->services()
        ->defaults()
        ->autowire()
        ->autoconfigure()
        ->public();

    // instanceof only applies to definitions registered after it, so it must come before load().
    $services->instanceof(ToolInterface::class)->tag('mautic_mcp.tool');

    // Integration/MauticMcpIntegration.php is registered in Config/config.php (services.integrations) with core's service ids, as every
    // Mautic Integration is, so autowiring does not load it.
    $services->load('MauticPlugin\\MauticMcpBundle\\', '../')
        ->exclude('../{'.implode(',', array_merge(MauticCoreExtension::DEFAULT_EXCLUDES, ['Integration/MauticMcpIntegration.php'])).'}');

    $services->set(ToolRegistry::class)->arg('$tools', tagged_iterator('mautic_mcp.tool'));
    $services->set(JsonRpcServer::class)->arg('$version', (require __DIR__.'/config.php')['version']);
};
