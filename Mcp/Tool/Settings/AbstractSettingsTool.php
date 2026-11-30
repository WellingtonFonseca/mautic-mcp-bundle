<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Settings;

use Mautic\CoreBundle\Helper\UserHelper;
use MauticPlugin\MauticMcpBundle\Exception\SettingsException;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Access\AbstractAccessTool;

/**
 * Shared by the settings tools: same ok/error helpers and read-only annotations as the access tools, plus the admin gate (the settings
 * are the Configurações screen, which is admin only) and the SettingsException handling.
 */
abstract class AbstractSettingsTool extends AbstractAccessTool
{
    public function __construct(protected UserHelper $userHelper)
    {
    }

    /**
     * @param callable(): array<string, mixed> $work
     *
     * @return array<string, mixed>
     */
    protected function run(callable $work, string $verb = 'read'): array
    {
        $user = $this->userHelper->getUser();
        if (!$user || !$user->isAdmin()) {
            return $this->error('Only an admin can '.$verb.' the settings.');
        }

        try {
            return $this->ok($work());
        } catch (SettingsException $e) {
            return $this->error($e->getMessage());
        }
    }
}
