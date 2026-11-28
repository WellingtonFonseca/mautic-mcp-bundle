<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Prompt;

/**
 * A recipe kept in a versioned Markdown file of the plugin that owns the subject. The file starts with a front matter block:
 * "---", the lines "name: ...", "title: ...", "description: ...", "---"; the rest is the recipe text.
 */
class MarkdownPrompt implements PromptInterface
{
    private string $name;
    private string $title;
    private string $description;
    private string $text;

    public function __construct(string $file)
    {
        $raw = @file_get_contents($file);
        if (false === $raw || !preg_match('/\A---\R(.*?)\R---\R(.*)\z/s', $raw, $parts)) {
            throw new \InvalidArgumentException(sprintf('MCP recipe "%s" is missing or has no front matter.', $file));
        }

        $meta = [];
        foreach (preg_split('/\R/', $parts[1]) as $line) {
            if (str_contains($line, ':')) {
                [$key, $value]   = explode(':', $line, 2);
                $meta[trim($key)] = trim($value);
            }
        }
        foreach (['name', 'title', 'description'] as $key) {
            if ('' === ($meta[$key] ?? '')) {
                throw new \InvalidArgumentException(sprintf('MCP recipe "%s" has no "%s" in its front matter.', $file, $key));
            }
        }

        $this->name        = $meta['name'];
        $this->title       = $meta['title'];
        $this->description = $meta['description'];
        $this->text        = ltrim($parts[2]);
    }

    public function name(): string
    {
        return $this->name;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function description(): string
    {
        return $this->description;
    }

    public function text(): string
    {
        return $this->text;
    }
}
