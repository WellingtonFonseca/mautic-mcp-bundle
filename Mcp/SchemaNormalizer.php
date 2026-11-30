<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp;

/**
 * Makes tool inputSchemas acceptable to strict consumers (OpenAI function calling via n8n):
 * every node has an explicit type, a free-form object gets typed additionalProperties,
 * an array without items gets typed items. Presentation only: tools never validate against it.
 */
final class SchemaNormalizer
{
    /**
     * Free-form values (e.g. permissions bundle:level => names, role definitions) may be scalars,
     * lists or objects; one typed level is declared, deeper nesting is described in the tool text.
     */
    private static function freeValue(): array
    {
        $scalar = ['type' => ['string', 'number', 'boolean']];

        return [
            'type'                 => ['string', 'number', 'boolean', 'array', 'object'],
            'items'                => $scalar,
            'properties'           => new \stdClass(),
            'additionalProperties' => $scalar,
        ];
    }

    /**
     * @param array<string, mixed> $schema
     *
     * @return array<string, mixed>
     */
    public static function normalize(array $schema): array
    {
        if (!isset($schema['type'])) {
            $schema['type'] = isset($schema['properties']) ? 'object' : (isset($schema['items']) ? 'array' : 'string');
        }
        $types = (array) $schema['type'];

        if (isset($schema['properties']) && is_array($schema['properties'])) {
            foreach ($schema['properties'] as $name => $child) {
                $schema['properties'][$name] = is_array($child) ? self::normalize($child) : $child;
            }
        }
        if (in_array('object', $types, true)) {
            if ([] === ($schema['properties'] ?? [])) {
                $schema['properties'] = new \stdClass();
            }
            $extra = $schema['additionalProperties'] ?? true;
            if (true === $extra || [] === $extra) {
                $schema['additionalProperties'] = self::freeValue();
            } elseif (is_array($extra)) {
                $schema['additionalProperties'] = self::normalize($extra);
            }
        }
        if (in_array('array', $types, true)) {
            $schema['items'] = is_array($schema['items'] ?? null) ? self::normalize($schema['items']) : ['type' => 'string'];
        }

        return $schema;
    }
}
