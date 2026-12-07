<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Glossary;

use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use MauticPlugin\MauticMcpBundle\Service\Glossary\GlossaryBuilder;

class GlossaryBuildTool extends AbstractGlossaryTool
{
    public function __construct(CorePermissions $security, private GlossaryBuilder $builder)
    {
        parent::__construct($security);
    }

    public function name(): string
    {
        return 'glossary_build';
    }

    public function description(): string
    {
        return 'Rebuild the AI glossary from the current field descriptions and free terms. WRITES: it rewrites only the derived glossary tables (no field, contact, segment or other Mautic data changes) and clears the stale flag. Idempotent: running it again with no field change gives the same glossary, so there is no dryRun. Returns entryCount, missingCount (fields still without a description), fieldCount and termCount. Call it when glossary_get says stale=true or builtAt is null. Needs lead:fields:full. Same as POST /api/mcp/glossary/build.';
    }

    public function inputSchema(): array
    {
        return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
    }

    public function annotations(): array
    {
        return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true];
    }

    protected function allowed(): array
    {
        return [];
    }

    protected function permission(): string
    {
        return 'lead:fields:full';
    }

    protected function run(array $args): array
    {
        return $this->builder->build('mcp');
    }
}
