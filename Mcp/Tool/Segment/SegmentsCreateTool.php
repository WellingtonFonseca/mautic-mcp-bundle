<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Segment;

class SegmentsCreateTool extends AbstractSegmentWriteTool
{
    public function name(): string
    {
        return 'segments_create';
    }

    public function description(): string
    {
        return 'WRITES (changes data): creates ONE segment (POST /api/mcp/segments). Needs lead:lists:create. name is required; alias is optional (given alias must be unused: 409 otherwise); isPublished defaults to true; filters are optional. The segment is ALWAYS public (isGlobal true) and never a preference-center segment: neither is accepted as input; change them in the Mautic screen. A "leadlist" filter may only name segments you can see. A published segment with filters is rebuilt right after the save (rebuild, default true; the report has "rebuild"). It never deletes anything and never touches contacts directly. dryRun is true by default: it validates and saves nothing, returning the report with a "confirmation" key; confirm_action applies it. Change an existing segment with segments_edit.';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => ['name' => ['type' => 'string', 'description' => 'Segment name (1 to 191 characters).'], 'alias' => ['type' => 'string', 'description' => 'Lowercase letters, digits, "_" or "-"; unused. Cannot be changed later by this tool.']]
                + $this->commonProperties()
                + [
                    'rebuild' => ['type' => 'boolean', 'default' => true, 'description' => 'Rebuild a published segment with filters right after the save.'],
                    'dryRun'  => ['type' => 'boolean', 'default' => true, 'description' => 'Default true: only reports, with a "confirmation" key (valid 7 days): confirm_action with that key and "sim" applies it. false creates directly, without a key.'],
                ],
            'required'             => ['name'],
            'additionalProperties' => false,
        ];
    }

    public function annotations(): array
    {
        return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false];
    }

    protected function allowed(): array
    {
        return ['name', 'alias', 'description', 'isPublished', 'publicName', 'category', 'prefix', 'filters', 'rebuild', 'dryRun'];
    }

    protected function run(array $args, bool $dryRun, bool $rebuild): array
    {
        return $this->writer->create($this->normalizeCategory($args), $dryRun, $rebuild);
    }
}
