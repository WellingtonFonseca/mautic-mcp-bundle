---
name: settings-replicate
title: Replicate one setting from a reference instance to another
description: Copy ONE setting (or one group) from a reference instance to a target: export, diff, dry-run, apply, verify.
---
# Replicate one setting from a reference instance to another

## When to use
The user asks to make a setting of a TARGET instance equal to the REFERENCE instance: "copy the column order", "replicate the prefixes". Replicate only what was asked, one key or one group at a time; never "all settings". Keys: `contact_columns`, `campaign_prefixes`, `segment_prefixes` (group `prefixes` = both).

## You need
- MCP connections to REFERENCE and TARGET, both as an admin user.
- Apply means "make equal to the reference" (mode `replace`): prefixes the target has and the reference does not are REMOVED from the list (campaigns/segments keep the prefix they have). Use `"modes": {"campaign_prefixes": "merge"}` to only add.

## Steps
1. REFERENCE `settings_export` `{"keys": ["<key or group>"]}`. Keep the whole result as it is (the payload).
2. TARGET `settings_diff` `{"settings": <payload>, "keys": ["<key or group>"]}`. Read-only. Per key: `changed`, `before`, `after`, `diff`, `warnings`, `error`. `changed=false` everywhere: stop, already equal.
3. Show the user the diff (added, removed, moved) and the warnings. Ask OK before step 4 when something is removed.
4. TARGET `settings_apply` with the same body plus `"source": "<reference instance>"` (dryRun is the default: still saves nothing). Add `"strict": true` to save nothing when anything is wrong.
5. TARGET `settings_apply` again with `"dryRun": false`. One write and one cache refresh.
6. Verify: TARGET `settings_diff` again: `changed=false` for the key.

## Examples
- Column order: step 1 `{"keys": ["contact_columns"]}`. A column alias that is not a contact field on the target is skipped with a warning (not an error); with `strict` the call fails instead.
- Prefixes: step 1 `{"keys": ["prefixes"]}`; both lists come in the payload. To copy only campaign prefixes use `["campaign_prefixes"]`.

## On error
- "Not in the allowlist": only the keys above exist; no secrets are ever exported.
- `error` on a key (plugin missing, none of the columns exists here): that key is not saved; non-strict saves the others.
- "config file is not writable": nothing can be saved; tell the user which instance (Admin must fix the file permission).
- "payload does not carry <key>": step 1 did not ask for that key; export it again.
- Permission error / "admin only": the connection is not an admin; stop and tell the user which instance.
