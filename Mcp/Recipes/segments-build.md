---
name: segments-build
title: Build a segment from a business description
description: Turn a request such as "customers who bought in the last 30 days" into segment filters using the glossary for the meaning of each field. Reads only; creating the segment is done by the user in Mautic.
---
# Build a segment

## When to use
The user describes a group of contacts in business words and wants the segment filters. This recipe reads and proposes; it creates nothing.

## You need
- MCP connection with `lead:fields:view` and `lead:lists:viewown` or `viewother`. See recipe `glossary` for the rebuild.

## Steps
1. `glossary_get` `{"search": "<business term>"}` for each term of the request. Use the `alias`, `type`, `values` and `meaning` of the entries. If `stale` is true follow step 2 of recipe `glossary` first.
2. Term with no entry or with `missing` true: stop and ask the user what it means. Never guess.
3. `fields_get` `{"object": "contact", "alias": "<alias>"}` to confirm the field exists, is published and has `columnPending` false.
4. `segments_list` `{"search": "<term>"}` to see whether a similar segment exists; `segment_get` `{"id": <id>}` shows its filters.
5. Propose the filters (glue, object, field, operator, value) with the meaning that justified each one. The user creates the segment in Mautic.

## Verify
- Each filter field came from a `glossary_get` entry with a meaning.
- No field with `columnPending` true is in the proposal.

## On error
- Permission error: the connection lacks `lead:fields:view` or `lead:lists:view*`; stop and tell the user.
- Field not found in step 3: the glossary is outdated; rebuild (recipe `glossary`; `glossary_build` needs `{"dryRun": false}` to write) and repeat.
