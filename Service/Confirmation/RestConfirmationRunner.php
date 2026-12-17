<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Service\Confirmation;

use Mautic\UserBundle\Entity\User;
use MauticPlugin\MauticMcpBundle\Exception\ConfirmationException;
use MauticPlugin\MauticMcpBundle\Mcp\ToolRegistry;
use MauticPlugin\MauticMcpBundle\Service\Access\AccessRoleDefinition;
use MauticPlugin\MauticMcpBundle\Service\Access\AccessUserDefinition;
use MauticPlugin\MauticMcpBundle\Service\Glossary\CustomObjectDescriptionWriter;
use MauticPlugin\MauticMcpBundle\Service\Settings\SettingsReplicator;
use MauticPlugin\MauticMcpBundle\Service\Settings\SettingsWriter;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Runs the REST write operations of the bundle again, for a confirmation key: the same services as the routes, as the current user, so every
 * guard of the operation runs again. Custom Objects keys (CUSTOM_OBJECTS_TOOLS) are replayed through their MCP tool. The key's "tool" is the name of the route's operation (REST_TOOLS).
 */
class RestConfirmationRunner
{
    public const SETTINGS_CONTACT_COLUMNS = 'settings_contact_columns_set';
    public const SETTINGS_PREFIXES        = 'settings_prefixes_set';
    public const SETTINGS_APPLY           = 'settings_apply';
    public const ACCESS_ROLES_APPLY       = 'access_roles_apply';
    public const ACCESS_USERS_APPLY       = 'access_users_apply';

    /** Custom Objects routes whose key stores the arguments of the equivalent MCP tool: replayed through that tool (same guards). */
    public const CUSTOM_OBJECTS_TOOLS = [
        'custom_objects_apply_definition',
        'custom_objects_delete_object',
        'custom_objects_edit_definition',
        'custom_objects_delete_field',
        'fields_apply_definition',
        'fields_create',
        'fields_edit',
        'fields_set_description',
        'fields_reorder',
        'fields_delete',
        'segments_create',
        'segments_edit',
    ];

    public function __construct(
        private SettingsWriter $writer,
        private SettingsReplicator $replicator,
        private AccessRoleDefinition $roles,
        private AccessUserDefinition $users,
        private TokenStorageInterface $tokens,
        private \Closure $registry,
        private ?CustomObjectDescriptionWriter $descriptions = null,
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

        if (in_array($tool, self::CUSTOM_OBJECTS_TOOLS, true)) {
            return $this->runTool($tool, $args, $dryRun);
        }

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

    /**
     * Replays a stored call through its MCP tool. A tool error is thrown, so the key stays valid.
     *
     * @param array<string, mixed> $args
     *
     * @return array<string, mixed>
     */
    private function runTool(string $name, array $args, bool $dryRun): array
    {
        if ('custom_objects_edit_definition' === $name && [] === ($args['changes'] ?? [])) {
            // a PATCH with only {dryRun:true} stores no changes: the tool refuses an empty edit
            throw new ConfirmationException('This simulation had no "changes" to apply; send the PATCH again with the changes and dryRun=true to get a new key.', 422);
        }
        $tool = ($this->registry)()->get($name);
        if (null === $tool) {
            throw new ConfirmationException('The tool of this key is not available (is the plugin enabled?).', 409);
        }
        if ('fields_delete' === $name && isset($args['alias'])) {
            $args['confirmAlias'] = $args['alias']; // the reviewed dry run, confirmed by key, is the confirmation fields_delete asks for
        }
        // The Custom Object field "description" is not an argument of the tool: the route kept it beside the call (PATCH: "_description"; a
        // definition: inside "customFields"). It is written here, after the real call, because the tool's own save never carries it.
        $description = is_string($args['_description'] ?? null) ? $args['_description'] : null;
        unset($args['_description']);
        $result = $tool->call($args + ['dryRun' => $dryRun]);
        if (!empty($result['isError']) || !is_array($result['structuredContent'] ?? null)) {
            throw new ConfirmationException((string) ($result['content'][0]['text'] ?? 'The tool refused the call.'), 409);
        }
        if (!$dryRun && null !== $this->descriptions && !$this->blocked($result['structuredContent'])) {
            if ('custom_objects_edit_definition' === $name && null !== $description && is_string($args['alias'] ?? null) && is_string($args['field'] ?? null)) {
                $this->descriptions->write($args['alias'], $args['field'], $description);
            } elseif ('custom_objects_apply_definition' === $name && is_string($result['structuredContent']['alias'] ?? null)) {
                $this->descriptions->writeExisting($result['structuredContent']['alias'], $this->descriptions->fromDefinition($args['definition'] ?? null));
            }
        }

        return $result['structuredContent'];
    }

    /** @param array<string, mixed> $result */
    private function blocked(array $result): bool
    {
        return false === ($result['applied'] ?? null) || !empty($result['blockedBy']);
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
