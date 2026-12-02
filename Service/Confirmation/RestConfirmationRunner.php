<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Service\Confirmation;

use Mautic\UserBundle\Entity\User;
use MauticPlugin\MauticMcpBundle\Exception\ConfirmationException;
use MauticPlugin\MauticMcpBundle\Service\Access\AccessRoleDefinition;
use MauticPlugin\MauticMcpBundle\Service\Access\AccessUserDefinition;
use MauticPlugin\MauticMcpBundle\Service\Settings\SettingsReplicator;
use MauticPlugin\MauticMcpBundle\Service\Settings\SettingsWriter;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Runs the REST write operations of the bundle again, for a confirmation key: the same services as the routes, as the current user, so every
 * guard of the operation runs again. The key's "tool" is the name of the route's operation (REST_TOOLS).
 */
class RestConfirmationRunner
{
    public const SETTINGS_CONTACT_COLUMNS = 'settings_contact_columns_set';
    public const SETTINGS_PREFIXES        = 'settings_prefixes_set';
    public const SETTINGS_APPLY           = 'settings_apply';
    public const ACCESS_ROLES_APPLY       = 'access_roles_apply';
    public const ACCESS_USERS_APPLY       = 'access_users_apply';

    public function __construct(
        private SettingsWriter $writer,
        private SettingsReplicator $replicator,
        private AccessRoleDefinition $roles,
        private AccessUserDefinition $users,
        private TokenStorageInterface $tokens,
    ) {
    }

    /**
     * @param array<string, mixed> $args stored arguments (no dryRun)
     *
     * @return array<string, mixed>
     */
    public function run(string $tool, array $args, bool $dryRun): array
    {
        $caller = $this->tokens->getToken()?->getUser();
        $source = (string) ($args['source'] ?? '');

        return match ($tool) {
            self::SETTINGS_CONTACT_COLUMNS => $this->admin($caller) ?? $this->writer->setContactColumns((array) ($args['columns'] ?? []), (bool) ($args['strict'] ?? false), $dryRun, $source),
            self::SETTINGS_PREFIXES        => $this->admin($caller) ?? $this->writer->setPrefixes((string) ($args['kind'] ?? ''), (array) ($args['prefixes'] ?? []), (string) ($args['mode'] ?? 'replace'), $dryRun, $source),
            self::SETTINGS_APPLY           => $this->admin($caller) ?? $this->replicator->replicate(
                (array) ($args['settings'] ?? []),
                isset($args['keys']) ? array_values(array_map('strval', (array) $args['keys'])) : null,
                (array) ($args['modes'] ?? []),
                (bool) ($args['strict'] ?? false),
                $dryRun,
                $source,
                true
            ),
            self::ACCESS_ROLES_APPLY => $caller instanceof User
                ? $this->roles->apply(array_values((array) ($args['definitions'] ?? [])), (string) ($args['mode'] ?? AccessRoleDefinition::MODE_REPLACE), $dryRun, (bool) ($args['strict'] ?? false), $caller, $source)
                : throw new ConfirmationException(),
            self::ACCESS_USERS_APPLY => $caller instanceof User
                ? $this->users->apply(array_values((array) ($args['definitions'] ?? [])), $dryRun, (bool) ($args['sendReset'] ?? false), $caller, $source)
                : throw new ConfirmationException(),
            default => throw new ConfirmationException(),
        };
    }

    /** Settings are for an admin (like the settings routes); never returns a value, it only throws. */
    private function admin(mixed $caller): null
    {
        if (!$caller instanceof User || !$caller->isAdmin()) {
            throw new ConfirmationException('Only an admin can change the settings.', 403);
        }

        return null;
    }
}
