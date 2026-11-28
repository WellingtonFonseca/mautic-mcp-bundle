<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool;

use MauticPlugin\MauticMcpBundle\Mcp\PromptRegistry;

/**
 * The cookbook for clients that only use tools (the same recipes are served by prompts/list and prompts/get).
 */
class GetRecipeTool implements AnnotatedToolInterface
{
    public function __construct(private PromptRegistry $registry)
    {
    }

    public function annotations(): array
    {
        return ['readOnlyHint' => true];
    }

    public function name(): string
    {
        return 'cookbook_recipes';
    }

    public function description(): string
    {
        return 'Read-only, writes nothing. The cookbook: step-by-step recipes for common tasks (e.g. cloning a Custom Object or its items to another instance), written for AI agents and using only the tools of this server. Without "name" it lists the recipes (name, title, description): START HERE when asked to do a multi-step task. With "name" it returns the full text of that recipe: follow it in order. The same recipes are available as MCP prompts (prompts/list, prompts/get).';
    }

    public function inputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => ['name' => ['type' => 'string', 'description' => 'Recipe name. Omit to list all recipes.']],
            'additionalProperties' => false,
        ];
    }

    public function outputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'recipes' => ['type' => 'array', 'description' => 'Listing (no "name" given).', 'items' => ['type' => 'object', 'properties' => [
                    'name'        => ['type' => 'string'],
                    'title'       => ['type' => 'string'],
                    'description' => ['type' => 'string'],
                ]]],
                'recipe' => ['type' => 'object', 'description' => 'The opened recipe ("name" given).', 'properties' => [
                    'name'  => ['type' => 'string'],
                    'title' => ['type' => 'string'],
                    'text'  => ['type' => 'string', 'description' => 'Markdown.'],
                ]],
            ],
        ];
    }

    public function call(array $args): array
    {
        if ([] !== array_diff(array_keys($args), ['name'])) {
            return $this->error('Unknown argument. Only "name" is accepted.');
        }

        if (!isset($args['name'])) {
            $content = ['recipes' => array_map(static fn ($p) => ['name' => $p->name(), 'title' => $p->title(), 'description' => $p->description()], $this->registry->all())];
        } else {
            $prompt = is_string($args['name']) ? $this->registry->get($args['name']) : null;
            if (null === $prompt) {
                return $this->error('Unknown recipe. Call this tool without "name" to list them.');
            }
            $content = ['recipe' => ['name' => $prompt->name(), 'title' => $prompt->title(), 'text' => $prompt->text()]];
        }

        return [
            'isError'           => false,
            'structuredContent' => $content,
            'content'           => [['type' => 'text', 'text' => json_encode($content, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]],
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
