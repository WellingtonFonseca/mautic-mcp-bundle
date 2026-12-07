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
        return 'Rebuild the AI glossary from the current field descriptions and free terms. WRITES: it rewrites only the derived glossary tables (no field, contact, segment or other Mautic data changes) and clears the stale flag. Idempotent: running it again with no field change gives the same glossary. dryRun is true by default: it computes the glossary from the current sources and only reports the counts, writing nothing; pass dryRun false to rebuild. Returns dryRun, entryCount, missingCount (fields still without a description), fieldCount and termCount. Call it when glossary_get says stale=true or builtAt is null. Needs lead:fields:full. Same as POST /api/mcp/glossary/build.';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => ['dryRun' => ['type' => 'boolean', 'default' => true, 'description' => 'Default true: only reports entryCount, missingCount, fieldCount and termCount, writes nothing. false rebuilds the glossary tables.']],
            'additionalProperties' => false,
        ];
    }

    public function annotations(): array
    {
        return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true];
    }

    protected function allowed(): array
    {
        return ['dryRun'];
    }

    protected function permission(): string
    {
        return 'lead:fields:full';
    }

    protected function run(array $args): array
    {
        $dryRun = $args['dryRun'] ?? true;
        if (!is_bool($dryRun)) {
            return ['error' => 'dryRun must be a boolean.'];
        }

        return ['dryRun' => $dryRun] + $this->builder->build('mcp', $dryRun);
    }
}
