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

return [
    'name'        => 'Mautic MCP',
    'description' => 'Prepares Mautic to receive AI agents through the MCP protocol, at /api/mcp, with OAuth2 login.',
    'version'     => '0.14.4',
    'author'      => 'Wellington Fonseca',
    'routes'      => [
        'api' => array_merge([
            'mautic_mcp_endpoint' => [
                'path'       => '/mcp',
                'controller' => 'MauticPlugin\\MauticMcpBundle\\Controller\\McpController::endpointAction',
                'method'     => ['POST', 'GET', 'DELETE'],
            ],
        ], $mcpAccessRoutes),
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
