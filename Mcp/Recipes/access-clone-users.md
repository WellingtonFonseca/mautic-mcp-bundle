---
name: access-clone-users
title: Clone users from a model instance to another instance
description: Copy users (same password hash, never tokens or API keys) from a source instance to a target, roles first, dry-run before apply, with verification.
---
# Clone users from a model instance to another instance

## When to use
Make the users of a TARGET instance equal to the users of a SOURCE (model) instance, with the same password. Users that exist only on the target are listed, never deleted.

## You need
- MCP connections to SOURCE and TARGET, both as an admin user (the export carries password hashes).
- Roles must exist on TARGET first.
- Never copy tokens, API keys or plain passwords: the tools do not return them, do not ask for them. The hash is never shown to the user; do not print it in your answer.

## Steps
1. ROLES FIRST. Follow recipe `access-clone-roles` until TARGET `access_diff` shows no change. A user whose role does not exist on the target is skipped.
2. SOURCE `access_users_export` `{}` (or `{"roleName": "<role>"}` for one role). Keep the `users` list as it is, including `passwordHash`.
3. TARGET `access_users_apply` `{"definitions": <users>, "dryRun": true}` (dryRun is the default; `sendReset` false). Read the report: per user `created`, `changed`, `changes`, `skipped`, `skipReasons`; top level `blockedBy`, `onlyOnTarget`, `applied` (false in a dryRun).
4. Show the user: users to create, to change (what changes), skipped with reasons, and `onlyOnTarget` (users that exist only on the target: they stay as they are). Ask OK.
5. Apply with the confirmation key (recipe `confirm-simulation`): show the report and `confirmation.key`, wait for the user's "<key> sim", then `confirm_action` `{"key": "<key>", "decision": "sim"}`; never re-call the tool with `"dryRun": false`. Keep `sendReset` false: with true each CREATED user gets a password-reset e-mail; use it only if the user asks.
6. Verify: TARGET `access_users_apply` again with `"dryRun": true`: every user must be `changed=false` and `skipped=false`.

## Verify
- Step 6 shows no change.
- TARGET `access_users_export` `{}` (or `access_users_list` `{"limit": 200}` once per `roleName`) has every username of the SOURCE export; compare `active` and role.
- Spot check: log in on the target with the same password as on the source (ask the user; do not do it for them).
- Report: created, updated, unchanged, skipped (with reason), only on target.

## On error
- `skipReasons` "role does not exist": go back to step 1 for that role, then repeat from step 3.
- `skipReasons` about the hash (unknown hash) or a new user without e-mail or hash: the export is incomplete or was edited; export again from the SOURCE.
- `skipReasons` "email used twice": two users share an e-mail on the source; the user must fix it there. Other users are still applied.
- `blockedBy` not empty: nothing is saved (guards run in the dryRun too): no deactivating yourself, no removing your own admin role, never leave no active admin. Read the messages, tell the user.
- Admin-only / permission error: the connection is not an admin; stop and tell the user which instance.
- Never delete users to "clean up" `onlyOnTarget` without the user's explicit OK; `access_user_delete` needs a dryRun first and `confirmUsername`.
