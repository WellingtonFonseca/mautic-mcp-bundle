<?php

declare(strict_types=1);

use MauticPlugin\MauticMcpBundle\Integration\MauticMcpIntegration;

// The /api/access/* routes. Until the Patches plugin drops its copy (same paths, same behaviour), they are not registered here, so the two
// bundles never register one path twice; once Patches no longer has the controllers, these take over.
$mcpAccessRoutes = class_exists('MauticPlugin\\MauticPatchesBundle\\Controller\\Api\\AccessRoleApiController') ? [] : (static function (): array {
    $role = 'MauticPlugin\\MauticMcpBundle\\Controller\\Api\\AccessRoleApiController::';
    $user = 'MauticPlugin\\MauticMcpBundle\\Controller\\Api\\AccessUserApiController::';
    $id   = ['id' => '\\d+'];

    return [
        'mautic_mcp_api_access_permissions'      => ['path' => '/access/permissions', 'controller' => $role.'permissionsAction', 'method' => 'GET'],
        'mautic_mcp_api_access_role_definition'  => ['path' => '/access/roles/definition', 'controller' => $role.'definitionAction', 'method' => 'GET'],
        'mautic_mcp_api_access_role_definitions' => ['path' => '/access/roles/definitions', 'controller' => $role.'definitionsAction', 'method' => 'GET'],
        'mautic_mcp_api_access_role_apply'       => ['path' => '/access/roles/apply', 'controller' => $role.'applyAction', 'method' => 'POST'],
        'mautic_mcp_api_access_user_definitions' => ['path' => '/access/users/definitions', 'controller' => $user.'definitionsAction', 'method' => 'GET'],
        'mautic_mcp_api_access_user_apply'       => ['path' => '/access/users/apply', 'controller' => $user.'applyAction', 'method' => 'POST'],
        'mautic_mcp_api_access_user_delete'      => ['path' => '/access/users/{id}/delete', 'controller' => $user.'deleteAction', 'method' => 'POST', 'requirements' => $id],
        'mautic_mcp_api_access_user_active'      => ['path' => '/access/users/{id}/active', 'controller' => $user.'activeAction', 'method' => 'POST', 'requirements' => $id],
        'mautic_mcp_api_access_user_reset'       => ['path' => '/access/users/{id}/reset', 'controller' => $user.'resetAction', 'method' => 'POST', 'requirements' => $id],
    ];
})();

// The read-only segment query routes (see SegmentApiController). "overview" lives under /segments/list/ because core's GET /api/segments/{id}
// has no requirement on {id} and would take /segments/overview as an id.
$mcpSegmentRoutes = (static function (): array {
    $seg = 'MauticPlugin\\MauticMcpBundle\\Controller\\Api\\SegmentApiController::';
    $id  = ['id' => '\\d+'];

    return [
        'mautic_mcp_api_segments_overview' => ['path' => '/segments/list/overview', 'controller' => $seg.'overviewAction', 'method' => 'GET'],
        'mautic_mcp_api_segment_stats'     => ['path' => '/segments/{id}/stats', 'controller' => $seg.'statsAction', 'method' => 'GET', 'requirements' => $id],
        'mautic_mcp_api_segment_usage'     => ['path' => '/segments/{id}/usage', 'controller' => $seg.'usageAction', 'method' => 'GET', 'requirements' => $id],
        'mautic_mcp_api_segment_contacts'  => ['path' => '/segments/{id}/contacts', 'controller' => $seg.'contactsAction', 'method' => 'GET', 'requirements' => $id],
    ];
})();

// The read-only campaign query route (see CampaignApiController); the other campaign queries use core's /api/campaigns routes.
$mcpCampaignRoutes = [
    'mautic_mcp_api_campaign_stats' => ['path' => '/campaigns/{id}/stats', 'controller' => 'MauticPlugin\\MauticMcpBundle\\Controller\\Api\\CampaignApiController::statsAction', 'method' => 'GET', 'requirements' => ['id' => '\\d+']],
];

// The /api/segments/{id}/rebuild and /api/plugins-installed routes. Until the Patches plugin drops its copy (same paths, same JSON), they are
// not registered here, so the two bundles never register one path twice; once Patches no longer has the controllers, these take over.
$mcpPatchesRoutes = class_exists('MauticPlugin\\MauticPatchesBundle\\Controller\\Api\\SegmentRebuildApiController') ? [] : [
    'mautic_mcp_api_segment_rebuild' => [
        'path'         => '/segments/{id}/rebuild',
        'controller'   => 'MauticPlugin\\MauticMcpBundle\\Controller\\Api\\SegmentRebuildApiController::rebuildAction',
        'method'       => 'POST',
        'requirements' => ['id' => '\\d+'],
    ],
    'mautic_mcp_api_plugins_installed' => [
        'path'       => '/plugins-installed',
        'controller' => 'MauticPlugin\\MauticMcpBundle\\Controller\\Api\\PluginsInstalledApiController::listAction',
        'method'     => 'GET',
    ],
];

// The settings routes (see SettingsApiController): allowlisted settings only.
$mcpSettingsRoutes = (static function (): array {
    $c = 'MauticPlugin\\MauticMcpBundle\\Controller\\Api\\SettingsApiController::';

    return [
        'mautic_mcp_api_settings_contact_columns' => ['path' => '/settings/contact-columns', 'controller' => $c.'contactColumnsAction', 'method' => 'GET'],
        'mautic_mcp_api_settings_prefixes'        => ['path' => '/settings/prefixes', 'controller' => $c.'prefixesAction', 'method' => 'GET'],
        'mautic_mcp_api_settings_contact_columns_set' => ['path' => '/settings/contact-columns', 'controller' => $c.'setContactColumnsAction', 'method' => 'POST'],
        'mautic_mcp_api_settings_prefixes_set'        => ['path' => '/settings/prefixes', 'controller' => $c.'setPrefixesAction', 'method' => 'POST'],
        'mautic_mcp_api_settings_export'          => ['path' => '/settings/export', 'controller' => $c.'exportAction', 'method' => 'GET'],
        'mautic_mcp_api_settings_diff'            => ['path' => '/settings/diff', 'controller' => $c.'diffAction', 'method' => 'POST'],
        'mautic_mcp_api_settings_apply'           => ['path' => '/settings/apply', 'controller' => $c.'applyAction', 'method' => 'POST'],
    ];
})();

// The read-only custom field types route (see FieldTypesApiController); under /mcp/ so core's /api/fields/{object} routes never take it.
$mcpFieldRoutes = [
    'mautic_mcp_api_fields_types' => ['path' => '/mcp/fields/types', 'controller' => 'MauticPlugin\\MauticMcpBundle\\Controller\\Api\\FieldTypesApiController::listAction', 'method' => 'GET'],
    'mautic_mcp_api_fields_usage'      => ['path' => '/mcp/fields/{object}/{alias}/usage', 'controller' => 'MauticPlugin\\MauticMcpBundle\\Controller\\Api\\FieldsApiController::usageAction', 'method' => 'GET', 'requirements' => ['object' => 'contact|company']],
    'mautic_mcp_api_fields_definition' => ['path' => '/mcp/fields/{object}/definition', 'controller' => 'MauticPlugin\\MauticMcpBundle\\Controller\\Api\\FieldsApiController::definitionAction', 'method' => 'GET', 'requirements' => ['object' => 'contact|company']],
    'mautic_mcp_api_fields_apply'      => ['path' => '/mcp/fields/{object}/definition/apply', 'controller' => 'MauticPlugin\\MauticMcpBundle\\Controller\\Api\\FieldsApiController::applyAction', 'method' => 'POST', 'requirements' => ['object' => 'contact|company']],
    'mautic_mcp_api_fields_create'     => ['path' => '/mcp/fields/{object}/create', 'controller' => 'MauticPlugin\\MauticMcpBundle\\Controller\\Api\\FieldsApiController::createAction', 'method' => 'POST', 'requirements' => ['object' => 'contact|company']],
    'mautic_mcp_api_fields_reorder'    => ['path' => '/mcp/fields/{object}/reorder', 'controller' => 'MauticPlugin\\MauticMcpBundle\\Controller\\Api\\FieldsApiController::reorderAction', 'method' => 'POST', 'requirements' => ['object' => 'contact|company']],
    'mautic_mcp_api_fields_delete'     => ['path' => '/mcp/fields/{object}/{alias}', 'controller' => 'MauticPlugin\\MauticMcpBundle\\Controller\\Api\\FieldsApiController::deleteAction', 'method' => 'DELETE', 'requirements' => ['object' => 'contact|company']],
    'mautic_mcp_api_fields_description' => ['path' => '/mcp/fields/{object}/{alias}/description', 'controller' => 'MauticPlugin\\MauticMcpBundle\\Controller\\Api\\FieldsApiController::descriptionAction', 'method' => 'PATCH', 'requirements' => ['object' => 'contact|company']],
    'mautic_mcp_api_custom_objects_field_description' => ['path' => '/mcp/custom-objects/{customObject}/fields/{alias}/description', 'controller' => 'MauticPlugin\\MauticMcpBundle\\Controller\\Api\\FieldsApiController::customObjectDescriptionAction', 'method' => 'PATCH'],
    'mautic_mcp_api_fields_edit'       => ['path' => '/mcp/fields/{object}/{alias}', 'controller' => 'MauticPlugin\\MauticMcpBundle\\Controller\\Api\\FieldsApiController::editAction', 'method' => 'PATCH', 'requirements' => ['object' => 'contact|company']],
];

// The confirmation of a dryRun (see ConfirmationApiController): the key is a UUID.
$mcpConfirmationRoutes = (static function (): array {
    $c   = 'MauticPlugin\\MauticMcpBundle\\Controller\\Api\\ConfirmationApiController::';
    $key = ['key' => '[0-9a-fA-F-]{36}'];

    return [
        'mautic_mcp_api_confirmations_list'  => ['path' => '/mcp/confirmations', 'controller' => $c.'listAction', 'method' => 'GET'],
        'mautic_mcp_api_confirmation_show'   => ['path' => '/confirmations/{key}', 'controller' => $c.'showAction', 'method' => 'GET', 'requirements' => $key],
        'mautic_mcp_api_confirmation_answer' => ['path' => '/confirmations/{key}', 'controller' => $c.'answerAction', 'method' => 'POST', 'requirements' => $key],
    ];
})();

// The segment write routes (see SegmentWriteApiController): under /mcp/ so core's /segments/{id} routes never take them.
$mcpSegmentWriteRoutes = (static function (): array {
    $c = 'MauticPlugin\\MauticMcpBundle\\Controller\\Api\\SegmentWriteApiController::';

    return [
        'mautic_mcp_api_segments_create' => ['path' => '/mcp/segments', 'controller' => $c.'createAction', 'method' => 'POST'],
        'mautic_mcp_api_segments_edit'   => ['path' => '/mcp/segments/{id}', 'controller' => $c.'editAction', 'method' => 'PATCH', 'requirements' => ['id' => '\\d+']],
    ];
})();

// The built AI glossary (see GlossaryApiController): under /mcp/ so core's routes never take them.
$mcpGlossaryRoutes = (static function (): array {
    $c = 'MauticPlugin\\MauticMcpBundle\\Controller\\Api\\GlossaryApiController::';

    return [
        'mautic_mcp_api_glossary'       => ['path' => '/mcp/glossary', 'controller' => $c.'listAction', 'method' => 'GET'],
        'mautic_mcp_api_glossary_build' => ['path' => '/mcp/glossary/build', 'controller' => $c.'buildAction', 'method' => 'POST'],
    ];
})();

return [
    'name'        => 'Mautic MCP',
    'description' => 'Prepares Mautic to receive AI agents through the MCP protocol, at /api/mcp, with OAuth2 login.',
    'version'     => '0.47.0',
    'author'      => 'Wellington Fonseca',
    'routes'      => [
        'api' => array_merge([
            'mautic_mcp_endpoint' => [
                'path'       => '/mcp',
                'controller' => 'MauticPlugin\\MauticMcpBundle\\Controller\\McpController::endpointAction',
                'method'     => ['POST', 'GET', 'DELETE'],
            ],
        ], $mcpAccessRoutes, $mcpSegmentRoutes, $mcpSegmentWriteRoutes, $mcpCampaignRoutes, $mcpPatchesRoutes, $mcpSettingsRoutes, $mcpFieldRoutes, $mcpConfirmationRoutes, $mcpGlossaryRoutes),
        'main' => [
            'mautic_mcp_confirmations_index' => [
                'path'       => '/mcp/confirmations/{page}',
                'controller' => 'MauticPlugin\\MauticMcpBundle\\Controller\\ConfirmationController::indexAction',
                'defaults'   => ['page' => 1],
                'requirements' => ['page' => '\\d+'],
            ],
            'mautic_mcp_confirmations_discard' => [
                'path'       => '/mcp/confirmations/discard/{key}',
                'controller' => 'MauticPlugin\\MauticMcpBundle\\Controller\\ConfirmationController::discardAction',
                'method'     => 'POST',
                'requirements' => ['key' => '[0-9a-fA-F-]{36}'],
            ],
        ],
        'public' => [
            'mautic_mcp_oauth_protected_resource' => [
                'path'       => '/.well-known/oauth-protected-resource',
                'controller' => 'MauticPlugin\\MauticMcpBundle\\Controller\\OAuthMetadataController::protectedResourceAction',
                'method'     => 'GET',
            ],
            'mautic_mcp_oauth_protected_resource_mcp' => [
                'path'       => '/.well-known/oauth-protected-resource/api/mcp',
                'controller' => 'MauticPlugin\\MauticMcpBundle\\Controller\\OAuthMetadataController::protectedResourceAction',
                'method'     => 'GET',
            ],
            'mautic_mcp_oauth_authorization_server' => [
                'path'       => '/.well-known/oauth-authorization-server',
                'controller' => 'MauticPlugin\\MauticMcpBundle\\Controller\\OAuthMetadataController::authorizationServerAction',
                'method'     => 'GET',
            ],
            'mautic_mcp_oauth_register' => [
                'path'       => '/oauth/mcp/register',
                'controller' => 'MauticPlugin\\MauticMcpBundle\\Controller\\OAuthRegisterController::registerAction',
                'method'     => ['POST', 'OPTIONS'],
            ],
        ],
    ],
    // Operator parameter (config/local.php): hosts a dynamically registered https redirect URI may use (comma list). Loopback http is always allowed.
    'parameters'  => [
        'mcp_dcr_redirect_hosts' => 'claude.ai,claude.com,chatgpt.com,vscode.dev',
    ],
    'menu'        => [
        'admin' => [
            'mautic.mcp.confirmations.menu.index' => [
                'route'     => 'mautic_mcp_confirmations_index',
                'iconClass' => 'ri-key-2-line',
                'priority'  => 5,
            ],
        ],
    ],
    'services'    => [
        'integrations' => [
            'mautic.integration.mauticmcp' => [
                'class'     => MauticMcpIntegration::class,
                'arguments' => [
                    'event_dispatcher',
                    'mautic.helper.cache_storage',
                    'doctrine.orm.entity_manager',
                    'session',
                    'request_stack',
                    'router',
                    'translator',
                    'monolog.logger.mautic',
                    'mautic.helper.encryption',
                    'mautic.lead.model.lead',
                    'mautic.lead.model.company',
                    'mautic.helper.paths',
                    'mautic.core.model.notification',
                    'mautic.lead.model.field',
                    'mautic.plugin.model.integration_entity',
                    'mautic.lead.model.dnc',
                ],
            ],
        ],
    ],
];
