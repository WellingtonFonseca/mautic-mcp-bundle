<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Segment;

use MauticPlugin\MauticMcpBundle\Exception\SegmentQueryException;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\AnnotatedToolInterface;
use MauticPlugin\MauticMcpBundle\Service\Segment\SegmentWriter;

/**
 * Shared base of segments_create and segments_edit: argument check, dryRun (default true) and SegmentWriter errors turned into isError results.
 * The permission and rule checks are in SegmentWriter, the same code the POST/PATCH /api/mcp/segments routes run.
 */
abstract class AbstractSegmentWriteTool implements AnnotatedToolInterface
{
    public function __construct(protected SegmentWriter $writer)
    {
    }

    public function outputSchema(): array
    {
        return ['type' => 'object'];
    }

    /**
     * @return string[] argument names this tool accepts
     */
    abstract protected function allowed(): array;

    /**
     * @param array<string, mixed> $args
     *
     * @return array<string, mixed>
     */
    abstract protected function run(array $args, bool $dryRun, bool $rebuild): array;

    public function call(array $args): array
    {
        $unknown = array_diff(array_keys($args), $this->allowed());
        if ([] !== $unknown) {
            return $this->error('Unknown argument: '.implode(', ', $unknown).'.');
        }
        $dryRun  = $args['dryRun'] ?? true;
        $rebuild = $args['rebuild'] ?? true;
        if (!is_bool($dryRun) || !is_bool($rebuild)) {
            return $this->error('"dryRun" and "rebuild" must be booleans.');
        }
        unset($args['dryRun'], $args['rebuild']);

        try {
            $content = $this->run($args, $dryRun, $rebuild);
        } catch (SegmentQueryException $e) {
            return $this->error($e->getMessage());
        }

        return [
            'isError'           => false,
            'structuredContent' => $content,
            'content'           => [['type' => 'text', 'text' => json_encode($content, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_PARTIAL_OUTPUT_ON_ERROR)]],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function error(string $message): array
    {
        return ['isError' => true, 'content' => [['type' => 'text', 'text' => $message]]];
    }

    /**
     * @return array<string, mixed>
     */
    protected function commonProperties(): array
    {
        return [
            'description' => ['type' => 'string', 'description' => 'What the segment is for.'],
            'isPublished' => ['type' => 'boolean', 'description' => 'Published segments are rebuilt and used by campaigns/emails.'],
            'publicName'  => ['type' => 'string', 'description' => 'Name shown to contacts.'],
            'category'    => ['type' => 'integer', 'minimum' => 0, 'description' => 'Category id. 0 = no category (on edit, 0 clears the current category).'],
            'prefix'      => ['type' => 'string', 'description' => 'Segment prefix (Patches rules apply, as on the Mautic screen).'],
            'filters'     => ['type' => 'array', 'description' => 'Segment filters in Mautic format (see segment_get for examples). A "leadlist" filter may only name segments you can see.', 'items' => ['type' => 'object']],
        ];
    }

    /**
     * Category 0 (or "0") means "no category": map it to null.
     *
     * @param array<string,mixed> $data
     *
     * @return array<string,mixed>
     */
    protected function normalizeCategory(array $data): array
    {
        if (array_key_exists('category', $data) && (0 === $data['category'] || '0' === $data['category'])) {
            $data['category'] = null;
        }

        return $data;
    }
}
