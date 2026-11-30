<?php

/**
 * Deterministic check: reads a tools/list JSON-RPC response on stdin (or file arg) and fails (exit 1)
 * on any inputSchema node that OpenAI function calling rejects: no type, object without properties,
 * additionalProperties without type, array without items.
 *
 *   curl -s -H "Authorization: Bearer $T" -d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}' $URL/api/mcp | php scripts/check-tool-schemas.php
 */
$data  = json_decode(stream_get_contents(null !== ($argv[1] ?? null) ? fopen($argv[1], 'r') : STDIN), true);
$tools = $data['result']['tools'] ?? null;
if (!is_array($tools)) {
    fwrite(STDERR, "no result.tools in input\n");
    exit(2);
}

function walk(mixed $n, string $path, array &$bad): void
{
    if (!is_array($n)) {
        return;
    }
    if (!isset($n['type'])) {
        $bad[] = "$path: no type";
    }
    $types = (array) ($n['type'] ?? []);
    if (in_array('object', $types, true) && !array_key_exists('properties', $n)) {
        $bad[] = "$path: object without properties";
    }
    if (in_array('array', $types, true) && !isset($n['items'])) {
        $bad[] = "$path: array without items";
    }
    foreach ($n['properties'] ?? [] as $k => $c) {
        walk($c, "$path/properties/$k", $bad);
    }
    if (isset($n['items'])) {
        walk($n['items'], "$path/items", $bad);
    }
    if (is_array($n['additionalProperties'] ?? null)) {
        walk($n['additionalProperties'], "$path/additionalProperties", $bad);
    }
    foreach (['anyOf', 'oneOf', 'allOf'] as $k) {
        foreach ($n[$k] ?? [] as $i => $c) {
            walk($c, "$path/$k/$i", $bad);
        }
    }
}

$bad = [];
foreach ($tools as $t) {
    walk($t['inputSchema'] ?? null, $t['name'].'/inputSchema', $bad);
}
foreach ($bad as $b) {
    echo $b, "\n";
}
echo count($tools), ' tools, ', count($bad), " offending nodes\n";
exit($bad ? 1 : 0);
