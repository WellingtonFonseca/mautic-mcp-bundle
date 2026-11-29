---
name: access-clone-roles
title: Clone roles from a model instance to another instance
description: Make the roles of a target instance equal to the roles of a source (model) instance: catalog, export, diff, dry-run, apply, verify.
---
# Clone roles from a model instance to another instance

## When to use
Make the roles of a TARGET instance (e.g. 8081) equal to those of a SOURCE (model) instance (e.g. 8080). Roles only; for users run `access-clone-users` after this recipe.

## You need
- MCP connections to SOURCE and TARGET, both as an admin user.
- The Patches plugin on both (the `access_*` write/export tools exist only then). If `access_roles_export` is missing from `tools/list`, stop: tell the user the Patches plugin is not installed on that instance.
- Apply means "make equal to the model" (mode `replace`): permissions the target role has and the model does not are REMOVED.

## Steps
1. TARGET `access_permissions_catalog` `{}`. Note which "bundle:level" it knows (only enabled plugins appear). Permissions of a plugin the target lacks will come back as `unknownPermissions`.
2. SOURCE `access_roles_export` `{}`. Keep the whole `roles` list as it is.
3. TARGET `access_diff` `{"definitions": <roles from step 2>}`. Read-only. Per role: it matches only when `changed=false` AND `unknownPermissions` is empty. Roles that exist only on TARGET are NOT listed here: compare names with TARGET `access_roles_list` and tell the user which exist only there (they are never deleted by this recipe).
4. TARGET `access_roles_apply_all` `{"definitions": <roles>, "mode": "replace", "dryRun": true, "source": "<source instance>"}` (dryRun is the default). Read the report: per role `created`, `added`, `removed`, `unknownPermissions`, `usersAffected`; top level `blockedBy`, `applied` (false in a dryRun).
5. Show the user the summary: roles to create, permissions added/removed, users affected. Ask OK before step 6, especially when `removed` is not empty or `usersAffected` is above 0.
6. TARGET `access_roles_apply_all` with the same body and `"dryRun": false`. All roles in one transaction: all saved or none. Add `"strict": true` to save nothing when any permission is unknown on the target.
7. Verify: TARGET `access_diff` again with the same `definitions`: every role must have `changed=false`. Any `unknownPermissions` left is expected (target does not know that permission) but report it.

## Verify
- Step 7 shows no change on every role.
- TARGET `access_roles_list` has every role name of the SOURCE export.
- Spot check one role: SOURCE and TARGET `access_role_get` `{"name": "<name>"}`: same `isAdmin` and permissions.
- Report: created, updated, unchanged, unknownPermissions, roles only on target.

## On error
- `blockedBy` not empty (guards, they run in the dryRun too): nothing is saved. Typical: the call would remove admin from the caller's own role, or leave no active admin. Read each message, tell the user, do not retry by other means; change the model or ask the user.
- `unknownPermissions` not empty: the target does not know those permissions (plugin missing or other version). Without `strict` they are skipped and the rest is saved. Ask the user whether that is fine; if not, install the plugin on the target first or use `strict: true`.
- "Role is twice in the request" / export fails because two roles share a name: fix the names on the SOURCE first.
- Permission error / "admin only": the connection is not an admin; stop and tell the user which instance.
- Tool not found: Patches plugin missing on that instance (see "You need").
- A second apply after success must report no change. If it does not, run step 7 and show the user the difference; do not loop applies.
