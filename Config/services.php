<?php

declare(strict_types=1);

use Mautic\CoreBundle\DependencyInjection\MauticCoreExtension;
use MauticPlugin\MauticMcpBundle\Mcp\JsonRpcServer;
use MauticPlugin\MauticMcpBundle\Mcp\Prompt\PromptInterface;
use MauticPlugin\MauticMcpBundle\Mcp\PromptRegistry;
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
    $services->instanceof(PromptInterface::class)->tag('mautic_mcp.prompt');

    // Integration/MauticMcpIntegration.php is registered in Config/config.php (services.integrations) with core's service ids, as every
    // Mautic Integration is, so autowiring does not load it.
    $services->load('MauticPlugin\\MauticMcpBundle\\', '../')
        ->exclude('../{'.implode(',', array_merge(MauticCoreExtension::DEFAULT_EXCLUDES, ['Integration/MauticMcpIntegration.php', 'Mcp/Prompt/MarkdownPrompt.php', 'Mcp/Tool/AccessPatches'])).'}');

    // Tools that wrap the Patches plugin's Access services: registered only when that plugin is installed.
    if (class_exists(\MauticPlugin\MauticPatchesBundle\Service\Access\AccessRoleDefinition::class)) {
        foreach (['AccessPermissionsCatalogTool', 'AccessRoleGetDefinitionTool', 'AccessRolesExportTool', 'AccessUsersExportTool', 'AccessRoleApplyDefinitionTool', 'AccessRolesApplyAllTool', 'AccessDiffTool', 'AccessRoleCreateTool', 'AccessRoleUpdateTool', 'AccessRoleDeleteTool', 'AccessUsersApplyTool', 'AccessUserCreateTool', 'AccessUserUpdateTool', 'AccessUserSetActiveTool', 'AccessUserDeleteTool', 'AccessUserSendPasswordResetTool'] as $tool) {
            $services->set('MauticPlugin\\MauticMcpBundle\\Mcp\\Tool\\AccessPatches\\'.$tool)->tag('mautic_mcp.tool');
        }
        // Recipes that use those tools (Mcp/Recipes/*.md, read by MarkdownPrompt).
        array_map(static fn (string $mcpRecipe) => $services->set('mautic_mcp.recipe.'.$mcpRecipe, \MauticPlugin\MauticMcpBundle\Mcp\Prompt\MarkdownPrompt::class)->args([__DIR__.'/../Mcp/Recipes/'.$mcpRecipe.'.md'])->tag('mautic_mcp.prompt'), ['access-clone-roles', 'access-clone-users', 'access-audit-permissions', 'access-edit-role-safely']);
    }

    $services->set(ToolRegistry::class)->arg('$tools', tagged_iterator('mautic_mcp.tool'));
    $services->set(PromptRegistry::class)->arg('$prompts', tagged_iterator('mautic_mcp.prompt'));
    $services->set(JsonRpcServer::class)->arg('$version', (require __DIR__.'/config.php')['version']);
};
