<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool\Field;

use MauticPlugin\MauticMcpBundle\Controller\Api\FieldTypesApiController;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\AnnotatedToolInterface;

/**
 * Wraps GET /api/mcp/fields/types (FieldTypesApiController, which checks lead:fields:view itself): the tool and the route answer the same.
 */
class FieldsTypesTool implements AnnotatedToolInterface
{
    public function __construct(private FieldTypesApiController $route)
    {
    }

    public function name(): string
    {
        return 'fields_types';
    }

    public function description(): string
    {
        return 'List the custom field types this Mautic supports (text, select, number, date, boolean, ...): for each type its alias, label and the keys its "properties" may carry (e.g. "list" for select), plus "listTypes", the types whose values come from a list. Use it to know which "type" a field can have. Read-only: changes nothing. Needs lead:fields:view. Same data as GET /api/mcp/fields/types.';
    }

    public function inputSchema(): array
    {
        return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
    }

    public function outputSchema(): array
    {
        return ['type' => 'object'];
    }

    public function annotations(): array
    {
        return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true];
    }

    public function call(array $args): array
    {
        if ([] !== $args) {
            return ['isError' => true, 'content' => [['type' => 'text', 'text' => 'Unknown argument: '.implode(', ', array_keys($args)).'.']]];
        }

        $response = $this->route->listAction();
        $content  = json_decode((string) $response->getContent(), true) ?: [];
        if ($response->getStatusCode() >= 400) {
            return ['isError' => true, 'content' => [['type' => 'text', 'text' => 'Permission denied: lead:fields:view is required.']]];
        }

        return [
            'isError'           => false,
            'structuredContent' => $content,
            'content'           => [['type' => 'text', 'text' => json_encode($content, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR)]],
        ];
    }
}
