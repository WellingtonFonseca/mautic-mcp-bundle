<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Mcp;

use Mautic\CoreBundle\Helper\UserHelper;
use MauticPlugin\MauticMcpBundle\Mcp\SchemaNormalizer;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Access\AccessDiffTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Access\AccessRoleApplyDefinitionTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Access\AccessRolesApplyAllTool;
use MauticPlugin\MauticMcpBundle\Service\Access\AccessRoleDefinition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * WEL-1204: OpenAI (via n8n) rejects schemas with an untyped node, e.g. additionalProperties without type.
 * A role exported by access_roles_export / access_role_get_definition carries "format"; it must pass the
 * input schema of the tools that take it back.
 */
#[Group('area:mcp')]
#[Group('risk:FLUXO')]
class ToolSchemaStrictTest extends TestCase
{
    /** @return array<string, array{0: \Closure, 1: string}> */
    public static function roleTools(): array
    {
        return [
            'access_diff'                  => [fn ($d, $h) => new AccessDiffTool($d, $h), 'definitions'],
            'access_roles_apply_all'       => [fn ($d, $h) => new AccessRolesApplyAllTool($d, $h), 'definitions'],
            'access_role_apply_definition' => [fn ($d, $h) => new AccessRoleApplyDefinitionTool($d, $h), 'definition'],
        ];
    }

    /** @return array<string, mixed> */
    private function schemaOf(\Closure $make): array
    {
        $tool = $make($this->createMock(AccessRoleDefinition::class), $this->createMock(UserHelper::class));

        return SchemaNormalizer::normalize($tool->inputSchema());
    }

    /** @return array<string, mixed> exactly what access_role_get_definition returns */
    private function exported(): array
    {
        return [
            'format'      => AccessRoleDefinition::FORMAT,
            'name'        => 'SchemaStrict · role',
            'description' => 'd',
            'isAdmin'     => false,
            'permissions' => ['contact:contacts' => ['viewown', 'create']],
        ];
    }

    /** @return array<string, mixed> the export as an OpenAI client sends it: permissions is a JSON-encoded object string */
    private function wire(array $def): array
    {
        $def['permissions'] = json_encode($def['permissions']);

        return $def;
    }

    /**
     * Minimal JSON-schema subset check (type, enum, properties, additionalProperties, items).
     *
     * @return string[] violations
     */
    private function violations(mixed $value, array $schema, string $path = ''): array
    {
        $types = (array) ($schema['type'] ?? []);
        $actual = match (true) {
            is_bool($value) => 'boolean',
            is_int($value), is_float($value) => 'number',
            is_string($value) => 'string',
            is_array($value) && array_is_list($value) => 'array',
            default => 'object',
        };
        if ([] !== $types && !in_array($actual, $types, true) && !('number' === $actual && in_array('integer', $types, true))) {
            return ["$path: $actual not in ".implode('|', $types)];
        }
        if (isset($schema['enum']) && !in_array($value, $schema['enum'], true)) {
            return ["$path: not in enum"];
        }
        $out = [];
        if ('object' === $actual) {
            $props = (array) ($schema['properties'] ?? []);
            foreach ((array) $value as $k => $v) {
                if (isset($props[$k])) {
                    $out = array_merge($out, $this->violations($v, $props[$k], "$path.$k"));
                } elseif (false === ($schema['additionalProperties'] ?? true)) {
                    $out[] = "$path.$k: additional property not allowed";
                } elseif (is_array($schema['additionalProperties'] ?? null)) {
                    $out = array_merge($out, $this->violations($v, $schema['additionalProperties'], "$path.$k"));
                }
            }
        } elseif ('array' === $actual && isset($schema['items'])) {
            foreach ($value as $i => $v) {
                $out = array_merge($out, $this->violations($v, $schema['items'], "$path[$i]"));
            }
        }

        return $out;
    }

    #[DataProvider('roleTools')]
    public function testExportedDefinitionWithFormatPassesInputSchema(\Closure $make, string $field): void
    {
        $schema = $this->schemaOf($make);
        $item = $this->wire($this->exported());
        $args = 'definitions' === $field ? [$field => [$item]] : [$field => $item];

        $this->assertSame([], $this->violations($args, $schema), 'format must be accepted');
    }

    #[DataProvider('roleTools')]
    public function testSchemaStillRejectsWrongFormatAndUnknownKeys(\Closure $make, string $field): void
    {
        $schema = $this->schemaOf($make);
        $wrap = fn (array $d) => 'definitions' === $field ? [$field => [$d]] : [$field => $d];

        $wire = $this->wire($this->exported());
        $this->assertNotSame([], $this->violations($wrap(['format' => 'other.v9'] + $wire), $schema));
        $this->assertNotSame([], $this->violations($wrap($wire + ['bogus' => 1]), $schema));
        // permissions must be the JSON string; a raw object is rejected by the strict schema
        $this->assertNotSame([], $this->violations($wrap(['permissions' => ['contact:contacts' => ['viewown']]] + $wire), $schema));
    }

    #[DataProvider('roleTools')]
    public function testRoleToolSchemaIsOpenAiStrict(\Closure $make): void
    {
        $this->assertSame([], $this->untyped($this->schemaOf($make), 'root'));
    }

    public function testNormalizerTypesFreeFormObjectsAndArrays(): void
    {
        $n = SchemaNormalizer::normalize([
            'type'       => 'object',
            'properties' => [
                'a' => ['type' => 'array'],
                'b' => ['type' => 'object'],
                'c' => ['description' => 'no type'],
                'd' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => true]],
            ],
        ]);

        $this->assertSame([], $this->untyped($n, 'root'));
        $this->assertSame('string', $n['properties']['a']['items']['type']);
        $this->assertEqualsCanonicalizing(['string', 'null'], (array) $n['properties']['c']['type']);
        // free-form object below the root becomes a JSON-string node
        $this->assertEqualsCanonicalizing(['string', 'null'], (array) $n['properties']['b']['type']);
        $this->assertArrayNotHasKey('properties', $n['properties']['b']);
    }

    public function testRoleToolPermissionsIsNullableJsonString(): void
    {
        $schema = $this->schemaOf(static::roleTools()['access_role_apply_definition'][0]);
        $perm = $schema['properties']['definition']['properties']['permissions'];

        $this->assertEqualsCanonicalizing(['string', 'null'], (array) $perm['type']);
        $this->assertArrayNotHasKey('properties', $perm);
    }

    public function testEveryObjectNodeRequiresAllDeclaredProperties(): void
    {
        foreach (static::roleTools() as $name => [$make]) {
            $this->assertSame([], $this->requiredGaps($this->schemaOf($make), $name), $name);
        }
    }

    /** @return string[] */
    private function requiredGaps(mixed $node, string $path): array
    {
        if (!is_array($node)) {
            return [];
        }
        $out = [];
        if (is_array($node['properties'] ?? null)) {
            foreach (array_keys($node['properties']) as $k) {
                if (!in_array($k, $node['required'] ?? [], true)) {
                    $out[] = "$path: required misses $k";
                }
                $out = array_merge($out, $this->requiredGaps($node['properties'][$k], "$path.$k"));
            }
        }
        if (isset($node['items'])) {
            $out = array_merge($out, $this->requiredGaps($node['items'], "$path.items"));
        }

        return $out;
    }

    public function testNormalizerKeepsExplicitStrictObjects(): void
    {
        $in = ['type' => 'object', 'properties' => ['x' => ['type' => 'string']], 'additionalProperties' => false];

        $n = SchemaNormalizer::normalize($in);

        $this->assertSame(['x'], $n['required']);
        $this->assertFalse($n['additionalProperties']);
        $this->assertEqualsCanonicalizing(['string', 'null'], (array) $n['properties']['x']['type']);

        $opt = SchemaNormalizer::normalize(['type' => 'object', 'properties' => ['x' => ['type' => 'string'], 'y' => ['type' => 'integer']], 'required' => ['x']]);
        $this->assertSame(['x', 'y'], $opt['required']);
        $this->assertSame('string', $opt['properties']['x']['type']);
        $this->assertEqualsCanonicalizing(['integer', 'null'], $opt['properties']['y']['type']);
    }

    /** @return string[] nodes lacking a type, additionalProperties lacking a type, arrays lacking items */
    private function untyped(mixed $node, string $path): array
    {
        if ($node instanceof \stdClass || !is_array($node)) {
            return [];
        }
        $out = [];
        if (!isset($node['type'])) {
            $out[] = "$path: no type";
        }
        $types = (array) ($node['type'] ?? []);
        if (in_array('array', $types, true) && !isset($node['items'])) {
            $out[] = "$path: array without items";
        }
        if (is_array($node['additionalProperties'] ?? null)) {
            $out = array_merge($out, $this->untyped($node['additionalProperties'], "$path.additionalProperties"));
        }
        if (isset($node['items'])) {
            $out = array_merge($out, $this->untyped($node['items'], "$path.items"));
        }
        if (is_array($node['properties'] ?? null)) {
            foreach ($node['properties'] as $k => $child) {
                $out = array_merge($out, $this->untyped($child, "$path.$k"));
            }
        }

        return $out;
    }
}
