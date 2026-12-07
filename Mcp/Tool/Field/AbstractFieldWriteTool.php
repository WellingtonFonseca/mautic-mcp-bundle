<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Field;

use MauticPlugin\MauticMcpBundle\Exception\FieldQueryException;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\AnnotatedToolInterface;
use MauticPlugin\MauticMcpBundle\Service\Field\FieldWriter;

/**
 * Shared base of the add-only custom-field write tools: they only create fields (never change or delete one), so destructive is false;
 * the same call twice creates nothing the second time (idempotent). dryRun is true unless the caller says false.
 */
abstract class AbstractFieldWriteTool implements AnnotatedToolInterface
{
    public const FIELD_PROPERTIES = [
        'alias'              => ['type' => 'string', 'description' => 'Field alias (a-z, 0-9, _; starts with a letter; up to 25 chars). Never renamed: a taken or reserved alias is refused.'],
        'label'              => ['type' => 'string'],
        'description'        => ['type' => 'string', 'description' => 'REQUIRED. What the field and its values mean (up to 1000 characters); the AI glossary uses this text. Saved with the field.'],
        'type'               => ['type' => 'string', 'description' => 'A type from fields_types (text, select, number, date, ...).'],
        'group'              => ['type' => 'string', 'description' => 'Default core.'],
        'isPublished'        => ['type' => 'boolean', 'default' => true],
        'isRequired'         => ['type' => 'boolean', 'default' => false],
        'isVisible'          => ['type' => 'boolean', 'default' => true],
        'isListable'         => ['type' => 'boolean', 'default' => true],
        'isUniqueIdentifier' => ['type' => 'boolean', 'default' => false],
        'order'              => ['type' => 'integer', 'description' => 'Ignored: a new field is always placed after the last existing field (existing fields are never reordered).'],
        'defaultValue'       => ['type' => ['string', 'number', 'boolean', 'null']],
        'properties'         => ['type' => 'object', 'description' => 'Type properties, e.g. {"list":[...]} for select (see fields_types).'],
    ];

    public function __construct(protected FieldWriter $writer)
    {
    }

    public function annotations(): array
    {
        return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true];
    }

    public function outputSchema(): array
    {
        return ['type' => 'object'];
    }

    /**
     * @return array<string, mixed>
     */
    protected static function dryRunProperty(): array
    {
        return ['type' => 'boolean', 'default' => true, 'description' => 'Default true: only reports what would be created, and the report carries a "confirmation" key (valid 7 days): confirm_action with that key and "sim" applies it. false creates the fields directly, without a key.'];
    }

    /**
     * @param array<string, mixed> $args    object, definition
     *
     * @return array<string, mixed>
     */
    protected function apply(array $args, mixed $dryRun): array
    {
        if (!is_bool($dryRun)) {
            return $this->error('"dryRun" must be a boolean.');
        }
        try {
            $content = $this->writer->apply($args, $dryRun);
        } catch (FieldQueryException $e) {
            return $this->error($e->getMessage());
        }

        return [
            'isError'           => false,
            'structuredContent' => $content,
            'content'           => [['type' => 'text', 'text' => json_encode($content, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_PARTIAL_OUTPUT_ON_ERROR)]],
        ];
    }

    /**
     * @param string[] $allowed
     * @param array<string, mixed> $args
     */
    protected function unknown(array $args, array $allowed): ?string
    {
        $unknown = array_diff(array_keys($args), $allowed);

        return [] === $unknown ? null : 'Unknown argument: '.implode(', ', $unknown).'.';
    }

    /**
     * @return array<string, mixed>
     */
    protected function error(string $message): array
    {
        return ['isError' => true, 'content' => [['type' => 'text', 'text' => $message]]];
    }
}
