<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp;

/**
 * Makes tool inputSchemas pass OpenAI function-calling STRICT mode (n8n MCP Client Tool -> AI Agent):
 * - every object has additionalProperties:false and "required" lists every property;
 * - an optional property stays required but its type also accepts "null" (coerceArguments() drops it);
 * - a free-form object (no declared properties) becomes a string holding a JSON object (coerceArguments() decodes it);
 * - every node has a type; only keywords OpenAI supports are kept (type, description, enum, properties, required,
 *   items, additionalProperties); "default" moves into the description.
 * Presentation only: tools see the original shape after coerceArguments().
 */
final class SchemaNormalizer
{
    private const KEEP = ['type', 'description', 'enum', 'properties', 'required', 'items', 'additionalProperties'];

    /**
     * @param array<string, mixed> $schema
     *
     * @return array<string, mixed>
     */
    public static function normalize(array $schema): array
    {
        $out = self::node($schema, true);

        // Root must be a plain object, never a string stand-in.
        return 'object' === $out['type'] ? $out : ['type' => 'object', 'properties' => new \stdClass(), 'required' => [], 'additionalProperties' => false];
    }

    /**
     * Turns the arguments a strict client sent back into what the tool expects: nulls are dropped,
     * JSON-string stand-ins for free-form objects are decoded.
     *
     * @param array<string, mixed> $schema the tool's ORIGINAL inputSchema
     * @param array<string, mixed> $args
     *
     * @return array<string, mixed>
     *
     * @throws \InvalidArgumentException clear message when a JSON-string argument is not a valid JSON object
     */
    public static function coerceArguments(array $schema, array $args): array
    {
        $out = self::coerce($schema, $args, '');

        return is_array($out) ? $out : $args;
    }

    private static function isFreeForm(array $schema): bool
    {
        return in_array('object', (array) ($schema['type'] ?? []), true) && [] === (array) ($schema['properties'] ?? []);
    }

    /**
     * @param array<string, mixed> $schema
     *
     * @return array<string, mixed>
     */
    private static function node(array $schema, bool $root = false): array
    {
        if (!isset($schema['type'])) {
            $schema['type'] = isset($schema['properties']) ? 'object' : (isset($schema['items']) ? 'array' : 'string');
        }
        $types = array_values(array_diff((array) $schema['type'], ['null']));
        $schema['type'] = 1 === count($types) ? $types[0] : $types;

        if (array_key_exists('default', $schema) && is_scalar($schema['default'])) {
            $schema['description'] = trim(($schema['description'] ?? '').' Default: '.json_encode($schema['default']).'.');
        }

        if (in_array('object', $types, true)) {
            if (self::isFreeForm($schema)) {
                if ($root) {
                    return ['type' => 'object', 'properties' => new \stdClass(), 'required' => [], 'additionalProperties' => false];
                }
                $schema = [
                    'type'        => 'string',
                    'description' => trim(($schema['description'] ?? '').' Pass as a JSON-encoded object string, e.g. "{\"key\":\"value\"}".'),
                ];
            } else {
                $required = (array) ($schema['required'] ?? []);
                $props    = [];
                foreach ((array) $schema['properties'] as $name => $child) {
                    $child = self::node(is_array($child) ? $child : ['type' => 'string']);
                    $props[$name] = in_array($name, $required, true) ? $child : self::nullable($child);
                }
                $schema['properties']           = $props;
                $schema['required']             = array_keys($props);
                $schema['additionalProperties'] = false;
            }
        } elseif (in_array('array', $types, true)) {
            $schema['items'] = is_array($schema['items'] ?? null) ? self::node($schema['items']) : ['type' => 'string'];
        }

        return array_intersect_key($schema, array_flip(self::KEEP));
    }

    /**
     * @param array<string, mixed> $node
     *
     * @return array<string, mixed>
     */
    private static function nullable(array $node): array
    {
        $node['type'] = array_values(array_unique([...(array) $node['type'], 'null']));
        if (isset($node['enum']) && !in_array(null, $node['enum'], true)) {
            $node['enum'][] = null;
        }

        return $node;
    }

    private static function coerce(array $schema, mixed $value, string $path): mixed
    {
        $types = (array) ($schema['type'] ?? []);

        if (in_array('object', $types, true)) {
            if (self::isFreeForm($schema)) {
                if (is_string($value)) {
                    $decoded = json_decode($value, true);
                    if (!is_array($decoded) || ([] !== $decoded && array_is_list($decoded))) {
                        throw new \InvalidArgumentException(sprintf('Argument "%s" must be a JSON-encoded object string (e.g. "{\"key\":\"value\"}").', $path));
                    }

                    return $decoded;
                }

                return $value;
            }
            if (!is_array($value)) {
                return $value;
            }
            $props = (array) $schema['properties'];
            foreach ($value as $key => $child) {
                if (null === $child) {
                    unset($value[$key]);
                } elseif (isset($props[$key]) && is_array($props[$key])) {
                    $value[$key] = self::coerce($props[$key], $child, '' === $path ? (string) $key : $path.'.'.$key);
                }
            }

            return $value;
        }
        if (in_array('array', $types, true) && is_array($value) && is_array($schema['items'] ?? null)) {
            foreach ($value as $i => $child) {
                $value[$i] = self::coerce($schema['items'], $child, $path.'['.$i.']');
            }
        }

        return $value;
    }
}
