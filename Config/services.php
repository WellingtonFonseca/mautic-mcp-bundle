<?php

declare(strict_types=1);

use Mautic\CoreBundle\DependencyInjection\MauticCoreExtension;
use MauticPlugin\MauticMcpBundle\Mcp\JsonRpcServer;
use MauticPlugin\MauticMcpBundle\Mcp\Prompt\PromptInterface;
use MauticPlugin\MauticMcpBundle\Mcp\PromptRegistry;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\ToolInterface;
use MauticPlugin\MauticMcpBundle\Mcp\ToolRegistry;
use MauticPlugin\MauticMcpBundle\Service\ClientRegistrar;
use MauticPlugin\MauticMcpBundle\Service\Confirmation\ConfirmationService;
use MauticPlugin\MauticMcpBundle\Service\Pkce;
use MauticPlugin\MauticMcpBundle\Service\Segment\SegmentRebuildLauncher;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service_closure;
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
        ->exclude('../{'.implode(',', array_merge(MauticCoreExtension::DEFAULT_EXCLUDES, ['Integration/MauticMcpIntegration.php', 'Mcp/Prompt/MarkdownPrompt.php'])).'}');

    // Recipes that use the access, segment and campaign tools (Mcp/Recipes/*.md, read by MarkdownPrompt).
    array_map(static fn (string $mcpRecipe) => $services->set('mautic_mcp.recipe.'.$mcpRecipe, \MauticPlugin\MauticMcpBundle\Mcp\Prompt\MarkdownPrompt::class)->args([__DIR__.'/../Mcp/Recipes/'.$mcpRecipe.'.md'])->tag('mautic_mcp.prompt'), ['access-clone-roles', 'access-clone-users', 'access-audit-permissions', 'access-edit-role-safely', 'segments-audit', 'segments-build', 'glossary', 'campaign-health', 'settings-replicate', 'confirm-simulation']);

    // A plain string argument cannot be autowired (the launcher runs mautic:segments:update in the background).
    $services->set(SegmentRebuildLauncher::class)->args(['%kernel.project_dir%', null]);

    // Core registers the columns dictionary under a service id, not its class name, so it is not autowired.
    $services->set(\MauticPlugin\MauticMcpBundle\Service\Settings\SettingsReader::class)->arg('$columnsDictionary', service('mautic.lead.columns.dictionary'));

    // Core's encryption helper and table prefix are not autowired by type here.
    $services->set(ConfirmationService::class)
        ->arg('$db', service('database_connection'))
        ->arg('$encryption', service('mautic.helper.encryption'))
        ->arg('$accessTokens', service('fos_oauth_server.access_token_manager'))
        ->arg('$tablePrefix', '%mautic.db_table_prefix%');

    $services->set(\MauticPlugin\MauticMcpBundle\Service\Confirmation\ConfirmationLister::class)
        ->arg('$db', service('database_connection'))
        ->arg('$encryption', service('mautic.helper.encryption'))
        ->arg('$tablePrefix', '%mautic.db_table_prefix%');

    // confirm_action runs the other tools: it takes the registry as a closure (the registry holds it).
    $services->set(\MauticPlugin\MauticMcpBundle\Mcp\Tool\ConfirmActionTool::class)->arg('$registry', service_closure(ToolRegistry::class));

    // The REST confirmation runner replays Custom Objects keys through their MCP tools: same closure.
    $services->set(\MauticPlugin\MauticMcpBundle\Service\Confirmation\RestConfirmationRunner::class)->arg('$registry', service_closure(ToolRegistry::class));

    // The glossary services read and write the mcp_* tables with the table prefix and DBAL connection (not autowired by type here).
    foreach ([\MauticPlugin\MauticMcpBundle\Service\Glossary\GlossaryState::class, \MauticPlugin\MauticMcpBundle\Service\Glossary\FieldDescriptionStore::class, \MauticPlugin\MauticMcpBundle\Service\Glossary\CustomObjectDescriptionWriter::class, \MauticPlugin\MauticMcpBundle\Service\Glossary\GlossaryBuilder::class, \MauticPlugin\MauticMcpBundle\Service\Glossary\GlossaryReader::class, \MauticPlugin\MauticMcpBundle\EventListener\CustomObjectDescriptionSubscriber::class] as $mcpGlossaryService) {
        $services->set($mcpGlossaryService)->arg('$db', service('database_connection'))->arg('$tablePrefix', '%mautic.db_table_prefix%');
    }

    $services->set(Pkce::class)->arg('$cache', service('mautic.helper.cache_storage'));
    $services->set(ClientRegistrar::class)->arg('$cache', service('mautic.helper.cache_storage'));
    $services->set(ToolRegistry::class)->arg('$tools', tagged_iterator('mautic_mcp.tool'));
    $services->set(PromptRegistry::class)->arg('$prompts', tagged_iterator('mautic_mcp.prompt'));
    $services->set(JsonRpcServer::class)->arg('$version', (require __DIR__.'/config.php')['version']);
};
