<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Segment;

use MauticPlugin\MauticMcpBundle\Exception\SegmentQueryException;

class SegmentsEditTool extends AbstractSegmentWriteTool
{
    public function name(): string
    {
        return 'segments_edit';
    }

    public function description(): string
    {
        return 'WRITES (changes data, destructive): edits ONE existing segment (PATCH /api/mcp/segments/{id}). Needs lead:lists:editown (own) or editother (checked first). changes may carry name, description, isPublished, publicName, category, prefix, filters (the FULL new list: it replaces the old one). REFUSED: changing alias; isGlobal and isPreferenceCenter (not accepted: change them in the Mautic screen); a "leadlist" filter naming a segment you cannot see; filters:[] (an empty list) unless confirmEmpty is true, always (422); category 0 clears the category. A filter change or a publish on a published segment rebuilds it right after the save (rebuild, default true), which changes who is in the segment. It never deletes a segment nor adds/removes contacts by hand. Report: changes{name:{from,to}}, filtersChanged, warnings[], rebuild. dryRun is true by default: it saves nothing and returns the report with a "confirmation" key; confirm_action applies it. Read first with segment_get.';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'id'           => ['type' => ['integer', 'string'], 'minimum' => 1, 'description' => 'Id of the existing segment (see segments_list).'],
                'changes'      => [
                    'type'                 => 'object',
                    'description'          => 'Only the properties to change.',
                    'properties'           => ['name' => ['type' => 'string', 'description' => '1 to 191 characters.']] + $this->commonProperties(),
                    'additionalProperties' => false,
                    'minProperties'        => 1,
                ],
                'rebuild'      => ['type' => 'boolean', 'default' => true, 'description' => 'Rebuild a published segment right after a filter change or publish.'],
                'confirmEmpty' => ['type' => 'boolean', 'default' => false, 'description' => 'Must be true to replace the filters of a segment by an empty list.'],
                'dryRun'       => ['type' => 'boolean', 'default' => true, 'description' => 'Default true: only reports, with a "confirmation" key (valid 7 days): confirm_action with that key and "sim" applies it. false edits directly, without a key.'],
            ],
            'required'             => ['id', 'changes'],
            'additionalProperties' => false,
        ];
    }

    public function annotations(): array
    {
        return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true];
    }

    protected function allowed(): array
    {
        return ['id', 'changes', 'rebuild', 'confirmEmpty', 'dryRun'];
    }

    protected function run(array $args, bool $dryRun, bool $rebuild): array
    {
        $id      = $args['id'] ?? null;
        if (is_string($id) && ctype_digit($id)) {
            $id = (int) $id;
        }
        $changes = $args['changes'] ?? null;
        $empty   = $args['confirmEmpty'] ?? false;
        if (!is_int($id) || $id < 1) {
            throw new SegmentQueryException('"id" must be a positive integer.', 400);
        }
        if (!is_array($changes) || [] === $changes || !is_bool($empty)) {
            throw new SegmentQueryException('"changes" must be an object with at least one field; "confirmEmpty" a boolean.', 400);
        }

        if (array_key_exists('category', $changes) && (0 === $changes['category'] || '0' === $changes['category'])) {
            $changes['category'] = null;
        }

        return $this->writer->edit($id, $changes, $dryRun, $rebuild, $empty);
    }
}
