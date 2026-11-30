<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Settings;

use Mautic\CoreBundle\Helper\UserHelper;
use MauticPlugin\MauticMcpBundle\Service\Settings\SettingsReader;

class SettingsContactColumnsGetTool extends AbstractSettingsTool
{
    public function __construct(UserHelper $userHelper, private SettingsReader $settings)
    {
        parent::__construct($userHelper);
    }

    public function name(): string
    {
        return 'settings_contact_columns_get';
    }

    public function description(): string
    {
        return 'Read the columns of the contacts list, in order (setting contact_columns of Configurações > Contatos): "columns" [{alias,label,known}] (known=false: the alias is not a field on this instance) and "available" [{alias,label}] with every alias this instance accepts (GET /api/settings/contact-columns). Read-only: changes nothing. Admin only, like the Configurações screen.';
    }

    public function inputSchema(): array
    {
        return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
    }

    public function call(array $args): array
    {
        if ($bad = $this->unknownArgs($args, [])) {
            return $this->error($bad);
        }

        return $this->run(fn (): array => $this->settings->contactColumns());
    }
}
