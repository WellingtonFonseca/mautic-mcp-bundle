<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Campaign;

use MauticPlugin\MauticMcpBundle\Exception\SegmentQueryException;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\AnnotatedToolInterface;
use MauticPlugin\MauticMcpBundle\Service\Campaign\CampaignReader;

/**
 * Shared base of the read-only campaign tools: unknown-argument check, "id" check, and CampaignReader errors turned into isError results.
 * The permission checks are in CampaignReader, the same code the /api/campaigns/* routes run.
 */
abstract class AbstractCampaignTool implements AnnotatedToolInterface
{
    public function __construct(protected CampaignReader $reader)
    {
    }

    public function annotations(): array
    {
        return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true];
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
    abstract protected function run(array $args): array;

    public function call(array $args): array
    {
        $unknown = array_diff(array_keys($args), $this->allowed());
        if ([] !== $unknown) {
            return $this->error('Unknown argument: '.implode(', ', $unknown).'.');
        }

        try {
            return $this->ok($this->run($args));
        } catch (SegmentQueryException $e) {
            return $this->error($e->getMessage());
        }
    }

    /**
     * @param array<string, mixed> $args
     */
    protected function id(array $args, string $key = 'id'): int
    {
        $value = $args[$key] ?? null;
        if (!is_int($value) && !(is_string($value) && ctype_digit($value))) {
            throw new SegmentQueryException("\"{$key}\" is required and must be an integer.", 400);
        }

        return (int) $value;
    }

    /**
     * @param array<string, mixed> $content
     *
     * @return array<string, mixed>
     */
    private function ok(array $content): array
    {
        return [
            'isError'           => false,
            'structuredContent' => $content,
            'content'           => [['type' => 'text', 'text' => json_encode($content, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR)]],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function error(string $message): array
    {
        return ['isError' => true, 'content' => [['type' => 'text', 'text' => $message]]];
    }
}
