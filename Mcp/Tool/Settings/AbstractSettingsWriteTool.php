<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Settings;

use Mautic\CoreBundle\Helper\UserHelper;
use MauticPlugin\MauticMcpBundle\Service\Settings\SettingsWriter;

/**
 * Shared by the settings write tools: one setting per tool. They overwrite the saved value, so the annotations say destructive; the
 * same value sent twice gives the same result (idempotent). dryRun is true unless the caller says false.
 */
abstract class AbstractSettingsWriteTool extends AbstractSettingsTool
{
    public function __construct(UserHelper $userHelper, protected SettingsWriter $writer)
    {
        parent::__construct($userHelper);
    }

    public function annotations(): array
    {
        return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true];
    }

    /**
     * @param array<string, mixed> $args
     */
    protected function dryRun(array $args): ?bool
    {
        $dryRun = $args['dryRun'] ?? true;

        return is_bool($dryRun) ? $dryRun : null;
    }

    /**
     * @param callable(): array<string, mixed> $work
     *
     * @return array<string, mixed>
     */
    protected function write(callable $work): array
    {
        return $this->run($work, 'change');
    }

    /**
     * @return array<string, mixed>
     */
    protected static function dryRunProperty(): array
    {
        return ['type' => 'boolean', 'default' => true, 'description' => 'Default true: only reports what would change, and the report carries a "confirmation" key (valid 7 days): confirm_action with that key and "sim" applies it. false saves directly, without a key.'];
    }

    /**
     * @return array<string, mixed>
     */
    protected static function sourceProperty(): array
    {
        return ['type' => 'string', 'description' => 'Free text for the audit entry, e.g. the origin instance.'];
    }
}
