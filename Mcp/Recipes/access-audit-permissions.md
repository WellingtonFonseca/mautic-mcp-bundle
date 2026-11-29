---
name: access-audit-permissions
title: Audit who can do something
description: Find which users hold a permission, using the user list, the permission check and the role definitions. Read-only.
---
# Audit who can do something

## When to use
Answer "who can do X?" (e.g. delete contacts, edit roles) on one instance. Read-only: nothing here writes.

## You need
- MCP connection to the instance with a user that can view users and roles (`user:users:view`, `user:roles:view`).
- The permission as "bundle:level:name", e.g. `lead:leads:deleteother`, `user:roles:edit`. If unsure of the name, call `access_permissions_catalog` `{}` (needs the Patches plugin) and pick it from "bundle:level" => names.

## Steps
1. `access_users_list` `{"active": true, "limit": 200}` (no paging: if `total` is greater than the count returned, call it once per role with `roleName`; if one role still has `total` greater than 200, split further with `search`). Only active users matter for "who can now"; run again with `"active": false` if the user wants inactive ones too. Keep id, username and role.
2. For each user: `access_user_check_permission` `{"userId": <id>, "permissions": ["<permission>"]}`. It returns `{permission: true|false}` and already counts admin roles (an admin role holds everything) and the own/other levels. Group the answers by role.
3. To explain WHY, for each role in the "true" group: `access_role_get` `{"name": "<role>"}`: `isAdmin` true means everything; otherwise read `permissions` ("bundle:level" => names). Several permissions can be asked in one call (list in `permissions`).
4. Report: permission, users who have it (username, role, why: admin role or listed in the role), users who do not, and roles that grant it.

## Verify
- Pick one user from each group and repeat step 2 for them with a second permission you know (e.g. `user:roles:view` for an admin: must be true).
- The number of users checked equals the `total` of step 1.

## On error
- Permission error on `access_user_check_permission` for another user: the connection lacks `user:users:view`; stop and tell the user.
- A permission name that no role holds returns false for everyone except admins: check the spelling in `access_permissions_catalog` before reporting "nobody".
- Role not found in step 3: the user list changed meanwhile; refresh with `access_roles_list`.
