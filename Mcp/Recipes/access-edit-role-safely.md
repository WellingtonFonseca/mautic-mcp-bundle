---
name: access-edit-role-safely
title: Edit a role safely
description: Change one role with a dry-run first: read the definition, send the new matrix, read removed/added and blockedBy, then apply.
---
# Edit a role safely

## When to use
Change the description, admin flag or permissions of ONE existing role on one instance. To copy roles between instances use `access-clone-roles`.

## You need
- MCP connection as an admin user.
- Remember: `permissions`, when sent, REPLACES the whole matrix. Start from the current matrix and change it; never send only the new permission.

## Steps
1. `access_role_get_definition` `{"name": "<role>"}`. Keep it: it is the "before" and your way back. (`access_role_get` also shows `userCount`, the number of users in the role.)
2. If a permission name is new to you: `access_permissions_catalog` `{}` to see valid "bundle:level" => names.
3. Build the new `permissions` from the one in step 1 (add or take out names). Do not rename the role (not supported).
4. `access_role_update` `{"name": "<role>", "permissions": <full new matrix>, "dryRun": true}` (dryRun is the default). Only send the fields you change; omitted fields keep their value.
5. Read the report: `added`, `removed`, `unknownPermissions`, `usersAffected`, `blockedBy`. Show the user what is added and removed and how many users are affected. Ask OK.
6. Apply with the confirmation key (recipe `confirm-simulation`): show the report and `confirmation.key`, wait for the user's "<key> sim", then `confirm_action` `{"key": "<key>", "decision": "sim"}`; never re-call the tool with `"dryRun": false`.

## Verify
- `access_role_get_definition` again: equals your new definition.
- `access_diff` `{"definitions": [<new definition>]}`: `changed=false`.
- For a permission you added or removed, `access_user_check_permission` for one user of that role.

## On error
- `blockedBy` not empty (guards run in the dryRun too; nothing is saved): typically removing admin from your own role, or leaving no active admin. Tell the user; pick another change.
- `unknownPermissions` not empty: that name is not valid here (typo, or plugin disabled). Fix it from step 2's catalog; do not apply with unknown names unless the user agrees.
- Error "admin role has no permission matrix": the role is admin; to give a matrix send `"isAdmin": false` too. Confirm with the user first: it takes full access away.
- Role not found: check the exact name with `access_roles_list`.
- Permission error / admin only: the connection is not an admin; stop.
- Wrong change applied: restore the "before" from step 1 with `access_role_apply_definition` `{"definition": <before>, "mode": "replace", "dryRun": true}`, show the report, then apply with `confirm_action` (recipe `confirm-simulation`) with the user's OK.
