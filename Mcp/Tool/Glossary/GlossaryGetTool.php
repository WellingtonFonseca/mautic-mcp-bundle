<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Glossary;

use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use MauticPlugin\MauticMcpBundle\Service\Glossary\GlossaryReader;

class GlossaryGetTool extends AbstractGlossaryTool
{
    public function __construct(CorePermissions $security, private GlossaryReader $reader)
    {
        parent::__construct($security);
    }

    public function name(): string
    {
        return 'glossary_get';
    }

    public function description(): string
    {
        return 'Read the AI glossary: what each field (contact, company, custom object) and business term means. Each entry has kind, term, object, alias, label, type, meaning, values, synonyms, missing (true = the field has no description yet, so its meaning is unknown: ask the user, do not guess). Read it before building segments or filters. Optional filters: "search" (part of term, alias, label or synonym), "object" (contact|company|custom_object), "customObject" (custom object alias), "missingOnly" (only entries without a meaning), "limit" (default 50, max 200), "offset". Always returns builtAt, stale, staleSince and missingCount: stale=true means fields changed since the last build, so the glossary may be outdated (call glossary_build if you may, else warn the user). Read-only: it never builds or changes anything. Needs lead:fields:view. Same data as GET /api/mcp/glossary.';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'search'       => ['type' => 'string', 'description' => 'Part of the term, alias, label or a synonym.'],
                'object'       => ['type' => 'string', 'enum' => ['contact', 'company', 'custom_object'], 'description' => 'Only entries of this object.'],
                'customObject' => ['type' => 'string', 'description' => 'Alias of a custom object (only its fields).'],
                'missingOnly'  => ['type' => 'boolean', 'default' => false, 'description' => 'Only entries whose field has no description yet.'],
                'limit'        => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'default' => 50],
                'offset'       => ['type' => 'integer', 'minimum' => 0, 'default' => 0],
            ],
            'additionalProperties' => false,
        ];
    }

    public function annotations(): array
    {
        return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true];
    }

    protected function allowed(): array
    {
        return ['search', 'object', 'customObject', 'missingOnly', 'limit', 'offset'];
    }

    protected function permission(): string
    {
        return 'lead:fields:view';
    }

    protected function run(array $args): array
    {
        $args['missingOnly'] = true === ($args['missingOnly'] ?? false);

        return $this->reader->search($args);
    }
}
