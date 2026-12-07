<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Glossary;

use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\AnnotatedToolInterface;

/**
 * Shared base of the glossary tools: unknown-argument check, permission check and the result envelope.
 */
abstract class AbstractGlossaryTool implements AnnotatedToolInterface
{
    public function __construct(protected CorePermissions $security)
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

    abstract protected function permission(): string;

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
        if (!$this->security->isGranted($this->permission())) {
            return $this->error('Permission denied: '.$this->permission().' is required.');
        }

        $content = $this->run($args);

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
