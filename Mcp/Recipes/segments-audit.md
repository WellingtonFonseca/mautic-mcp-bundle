---
name: segments-audit
title: Audit segments (empty, unused, stale)
description: Find segments that are empty, unpublished, never built or used by nothing, with the segment query tools. Read-only.
---
# Audit segments

## When to use
Clean-up question: "which segments are empty or unused?", "can I delete segment X?". Read-only: nothing here writes or deletes; the decision to delete stays with the user.

## You need
- MCP connection with a user that can view segments (`lead:lists:viewown` or `viewother`). To see campaign and e-mail names in step 3 also `campaign:campaigns:view*` and `email:emails:view*`.

## Steps
1. `segments_list` `{"limit": 100}`. If `total` is greater than `count`, repeat with `"start"` raised by 100 until all are read. Keep id, name, published, contactCount, filterCount.
2. Candidates: `contactCount` 0 (empty), `published` false. Contact counts come from the cache of the last build; a segment that was never built shows 0.
3. For each candidate: `segment_usage` `{"id": <id>}`. Empty `campaigns`, `segments` and `emails` means nothing uses it; `canDelete` false means other segments filter on it.
4. For each candidate: `segment_stats` `{"id": <id>}` (default last 30 days): `lastBuilt` null = never built; `days` with no `added` or `removed` = no movement in the period. Use `dateFrom` for a longer period (max 366 days).
5. To show who is in a small segment: `segment_contacts` `{"id": <id>, "limit": 20}`.
6. To explain what a filter field means in a report, read `glossary_get` (recipe `glossary`); never guess a field's meaning.
7. Report in groups: empty and unused (candidates to delete), empty but used (check the filters with `segment_get`), never built, unpublished. For each: id, name, why.

## Verify
- Each segment reported as "unused" had empty `campaigns`, `segments` and `emails` in step 3.
- The number of segments checked equals the `total` of step 1.

## On error
- Permission error on step 1: the connection lacks `lead:lists:view*`; stop and tell the user.
- "Segment not found" in steps 3 to 5: it was deleted meanwhile; drop it from the report.
- `segment_usage` lists no campaign names without `campaign:campaigns:view*`: say the list may be incomplete.
