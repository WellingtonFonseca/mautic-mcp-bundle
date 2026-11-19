<?php

declare(strict_types=1);

use MauticPlugin\MauticMcpBundle\Integration\MauticMcpIntegration;

return [
    'name'        => 'Mautic MCP',
    'description' => 'Prepares Mautic to receive AI agents through the MCP protocol, at /api/mcp, with OAuth2 login.',
    'version'     => '0.1.1',
    'author'      => 'Wellington Fonseca',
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
