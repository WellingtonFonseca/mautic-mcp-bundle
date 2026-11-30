<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool;

use Doctrine\ORM\EntityManagerInterface;
use Mautic\CoreBundle\Helper\AppVersion;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\PluginBundle\Entity\Integration;
use Mautic\PluginBundle\Entity\Plugin;

/**
 * Same data and permission as GET /api/plugins-installed (PluginsInstalledApiController of this bundle).
 */
class ListInstalledPluginsTool implements AnnotatedToolInterface
{
    public function __construct(
        private EntityManagerInterface $em,
        private CorePermissions $permissions,
        private AppVersion $appVersion,
    ) {
    }

    public function annotations(): array
    {
        return ['readOnlyHint' => true];
    }

    public function name(): string
    {
        return 'list_installed_plugins';
    }

    public function description(): string
    {
        return 'List the plugins installed in THIS Mautic instance (plugins table) with their installed version, plus the Mautic core version. Read-only: changes nothing. Use it to find instances running outdated plugins. Requires the plugin:plugins:manage permission. Each plugin: name, bundle, version, isMissing (files gone from disk), published (at least one integration published).';
    }

    public function inputSchema(): array
    {
        return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
    }

    public function outputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'mauticVersion' => ['type' => 'string'],
                'plugins'       => [
                    'type'  => 'array',
                    'items' => [
                        'type'       => 'object',
                        'properties' => [
                            'name'      => ['type' => 'string'],
                            'bundle'    => ['type' => 'string'],
                            'version'   => ['type' => ['string', 'null']],
                            'isMissing' => ['type' => 'boolean'],
                            'published' => ['type' => 'boolean'],
                        ],
                    ],
                ],
            ],
            'required' => ['mauticVersion', 'plugins'],
        ];
    }

    public function call(array $args): array
    {
        if (!$this->permissions->isGranted('plugin:plugins:manage')) {
            return ['isError' => true, 'content' => [['type' => 'text', 'text' => 'You do not have permission to view plugins.']]];
        }

        $plugins = [];
        foreach ($this->em->getRepository(Plugin::class)->findBy([], ['name' => 'ASC']) as $plugin) {
            $plugins[] = [
                'name'      => $plugin->getName(),
                'bundle'    => $plugin->getBundle(),
                'version'   => $plugin->getVersion(),
                'isMissing' => (bool) $plugin->getIsMissing(),
                'published' => $plugin->getIntegrations()->exists(
                    static fn (int|string $key, Integration $integration): bool => $integration->getIsPublished()
                ),
            ];
        }

        $content = ['mauticVersion' => $this->appVersion->getVersion(), 'plugins' => $plugins];

        return [
            'isError'           => false,
            'structuredContent' => $content,
            'content'           => [['type' => 'text', 'text' => json_encode($content, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]],
        ];
    }
}
