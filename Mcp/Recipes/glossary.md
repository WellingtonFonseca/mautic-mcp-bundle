---
name: glossary
title: Read and refresh the AI glossary
description: Look up what fields and business terms mean before using them, and rebuild the glossary when it is stale. Reads; the only write is the rebuild of the derived glossary.
---
# AI glossary

## When to use
Before you build or explain a segment, filter or report that uses a field or a business term ("hot lead", "customer"). Read the meaning from the glossary; never guess it from the field name.

## You need
- MCP connection with `lead:fields:view` (read). To rebuild also `lead:fields:full`.

## Steps
1. `glossary_get` `{"search": "<term, alias or label>"}`. Read `meaning`, `values` and `synonyms` of each entry. Raise `offset` when `total` is greater than the entries returned.
2. Check `stale` and `builtAt` of the answer. `builtAt` null or `stale` true: the glossary may be outdated. If you have `lead:fields:full`, call `glossary_build` `{}` first (dryRun defaults to true: it only reports the counts), then `{"dryRun": false}` to rebuild (idempotent; it only rewrites the derived glossary) and repeat step 1. Otherwise tell the user the glossary is outdated and who can rebuild it.
3. An entry with `missing` true has no description: tell the user and ask for its meaning. To list them all: `glossary_get` `{"missingOnly": true}`. Never invent a meaning.

## Verify
- Every field you use was found in `glossary_get` with a `meaning`, or you told the user it is missing.
- `stale` is false after a rebuild (true again means a field description changed meanwhile: repeat once).

## On error
- Permission denied on `glossary_get`: the connection lacks `lead:fields:view`; stop and tell the user.
- Permission denied on `glossary_build`: do not retry; warn the user that the glossary is outdated.
