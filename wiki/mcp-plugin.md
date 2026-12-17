# MauticMcpBundle (the MCP plugin)

`mautic-mcp-bundle-5` owns the one MCP endpoint `POST /api/mcp` of each Mautic instance, so an AI agent (an n8n AI Agent) works with Mautic through OAuth2.
It serves tools (read and write, access tools run alone, the /api/access/* routes live here), OAuth2 discovery and a settings modal.
Must not break: the modal of the other plugins and every other page (the scripts it injects run on every page).

## Design decisions

- `/api/mcp` belongs to this plugin alone. Two plugins cannot own the same path: the second route is lost.
- The other plugins (n8n-dispatch, patches, Custom Objects) will hand their tools to this plugin. They never register their own `/api/mcp`.
- Without this plugin, the other plugins work as before. Without them, this plugin lists only its own tools.
- The firewall `api` of Mautic covers `^/api`: a route under `/api/mcp` gets the OAuth2 Bearer check with no extra code.
- n8n connects one MCP Client node per instance (one URL, one OAuth2 credential each). The tools come from the server.
- Every tool that writes or deletes must implement `AnnotatedToolInterface` (readOnlyHint, destructiveHint, idempotentHint, openWorldHint). `tools/list` emits `annotations` only when the array is not empty. Without it, MCP clients assume the tool is not read-only and cannot ask before writes.
- The "Ativo" switch of the modal switches nothing today. It may become the off switch of `/api/mcp`.


## Files

```json
{
  "Integration/MauticMcpIntegration.php": "gives the tile and the settings modal (no keys, no features). NAME 'MauticMcp', service `mautic.integration.mauticmcp` in Config/config.php. Core finds an integration by its FILE name.",
  "Service/Changelog.php": "reads CHANGELOG.md (one block per day, newest first). Format: ../wiki/plugin-changelog.md.",
  "Resources/views/Integration/_settings_tabs.html.twig": "the 'custom' note of the first tab. It includes _about and _changelog.",
  "Resources/js/plugin-about-tab.js": "moves the About block into the FIRST tab and makes it the active one.",
  "Resources/js/plugin-changelog-tab.js": "moves the change log into the LAST tab.",
  "EventListener/PluginSettingsTabsSubscriber.php": "injects the CSS and both scripts on `page.header.left`.",
  "Assets/img": "icon.png and mauticmcp.png (the same file, the tile icon), icon.svg (source of the disc), logo.svg (the colored atom)."
}
```

## OAuth2 discovery

- Public routes (firewall `public`): `/.well-known/oauth-protected-resource` (also `.../api/mcp`, RFC 9728) and `/.well-known/oauth-authorization-server` (RFC 8414). They point to Mautic's own `/oauth/v2/authorize` and `/oauth/v2/token`. URLs come from `site_url`.
- The 401 of `/api/mcp` (only that route) gets `WWW-Authenticate: Bearer resource_metadata="..."` from `WwwAuthenticateSubscriber`. Other `/api` 401s are unchanged.
- Dynamic client registration (RFC 7591): `POST /oauth/mcp/register` (`OAuthRegisterController`, `ClientRegistrar`), always on while published, CORS `*`. Rate limit: 20/h per IP (IPv6 per /64) plus 200/h global, fixed window (key carries the hour bucket); a refused call charges nothing. https redirect hosts must be in param `mcp_dcr_redirect_hosts` (default claude.ai, claude.com, chatgpt.com, vscode.dev; exact host match, userinfo refused); loopback http any port. Clients are named `MCP · <name>`, have no role (never client_credentials) and are marked in plugin table `mcp_oauth_client` (created lazily, no migrations). `PkceSubscriber` requires S256 for them only (`isRegisteredClient` fails closed on DB error). Token is valid for the whole `/api` (no audience binding; `resource` ignored). Register reuses an existing registered client only when the caller sends its `client_id` + `client_secret` in the body (same name and redirect URIs); the endpoint is unauthenticated, so the secret is never returned without that proof. Confirmation keys are checked by user only (stored `client_id` is for display). No cleanup of registered clients. No secret in the documents.
- Core `ApiSubscriber` rewraps JSON error bodies on `/oauth` paths to `{errors:[{message,code,type}]}` (PKCE errors too); status codes stay right.
- Integration unpublished: the metadata routes return 404 and the header is not sent.
- `code_challenge_methods_supported` announces S256 only. Mautic's OAuth2 (FOSOAuthServer) does not check PKCE: `PkceSubscriber` does. Codes issued without `code_challenge` stay valid for hand-made clients (e.g. n8n).

## The settings modal

- Core builds the tabs of the modal and gives a plugin no hook to add one. The twig blocks carry `data-onload-callback`; core calls `Mautic.mcpAboutTab` and `Mautic.mcpChangelogTab`.
- Tab order: Sobre, Habilitar/Autenticar, Histórico de mudanças.
- The About tab shows the icon (160px, centered), the plugin name as a title (h4, `mcp-about__title`) and a text. The text comes from the key `mautic.mcp.settings.about.text` (pt_BR and en_US). It talks about the plugin only, not about what it does or does not do yet.
- The modal is 780px wide (`.modal-dialog:has(.mcp-about-block)`), the width of the resend modal of n8n-dispatch. Only this modal is widened.
- The text size is the 14px of core; the CSS sets none.
- The icon is the Mautic blue disc (#4E5E9E) with a long shadow and the atom on top (blue outline circles, yellow core, black outline).

The three other plugins have a copy of this tab with their own prefix (../wiki/plugin-changelog.md, "The About tab").

## Tests

- PHPUnit (area plugin-settings): `docker exec --user www-data mautic-mautic_web-1 sh -c "cd /var/www/html/docroot/plugins/MauticMcpBundle && php /var/www/html/vendor/bin/phpunit --do-not-cache-result"`.
- Node: `node --test 'Tests/js/*.test.js'` in the same folder. `Tests/js/fake-page.js` is the shared fake jQuery.
- Browser: `scripts/5/e2e/tests/mcp-settings.spec.js` (tile, tab order, width 780px, icon centered, change log), light and dark.
- Infection: `infection.json5` in the plugin (Service and EventListener). Hand breaks of the two scripts: the equivalent survivor is the `!$content.length` guard (the `!$tabs.length` guard repeats it).

## Install

- The mount is in `mautic-5/docker-compose.yml` (`../mautic-mcp-bundle-5` to `docroot/plugins/MauticMcpBundle`).
- The tile appears after a version bump, `cache:clear`, `mautic:plugins:reload`, and opening Settings > Plugins (that writes the integration row).

## Traps

- A new integration row needs the version of `Config/config.php` to change, or the reload creates no integration and no tile.
- The tile icon is `Assets/img/mauticmcp.png`, not `icon.png`. A test checks that the two files are the same.
- A callback or id without the `mcp` prefix can clash with the patches plugin: its scripts run on the same pages.
- `getDescription()` must stay unset: core draws it above the tabs.

## Access routes (/api/access/*)
- The routes are registered in `Config/config.php` only when the Patches plugin has no `AccessRoleApiController` (`class_exists` check), so one path is never registered twice while Patches still ships its copy.
- Do not drop the check until Patches has removed its controllers.
- Same gate for `POST /api/segments/{id}/rebuild` and `GET /api/plugins-installed` (`$mcpPatchesRoutes`, checks Patches' `SegmentRebuildApiController`). With Patches on, its copy answers; the MCP controllers stay unrouted.

## Tool input schemas
- `tools/list` passes every `inputSchema` through `SchemaNormalizer::normalize` to satisfy OpenAI STRICT mode (n8n): every object has `additionalProperties:false` and `required` lists ALL properties; optional ones accept `null`; a free-form object (no declared `properties`) is exposed as a string holding a JSON object; only OpenAI-supported keywords stay (`default` moves into the description).
- `JsonRpcServer` runs `SchemaNormalizer::coerceArguments` (against the ORIGINAL schema) before `tool->call`: drops nulls, decodes the JSON strings; invalid JSON returns `isError` text. Tools still see the original shape, so new tools need no special schema work. Declare real `properties` instead of a free-form object when the keys are known. `scripts/check-tool-schemas.php` checks a live server (needs a token).

## dryRun confirmation key
- A write tool (and the REST write routes via `ConfirmationService::withKey`) returns a `confirmation` block in its dryRun report. `confirm_action` and `POST /api/confirmations/{key}` answer it. `dryRun=false` still saves directly.
- Stored args are encrypted. A key is deleted only after the apply succeeded: it is claimed before applying and put back when the apply fails or is blocked.
- Keys last 7 days; `mautic:mcp:confirmations:purge` deletes expired ones.
- Unknown, expired and foreign keys give the same 404 (no hint of existence).
- A new write tool needs a runner entry (`RestConfirmationRunner` for REST), or its key cannot be applied.

## Custom Object field description
- The Custom Objects plugin is untouched (Plan A): the modal textarea comes from a form type extension; its JS copies panel inputs by id suffix.
- REST: the plugin editor refuses unknown keys and the importer ignores them. `description` is validated and stripped on `kernel.request`, then written after the real save (PATCH: on the successful response; PUT definition: for existing fields too, the importer saves nothing for them).
- A dry-run PATCH keeps the text in its confirmation key; "sim" on `/api/confirmations` writes it.
- Segment write routes `POST /api/mcp/segments` and `PATCH /api/mcp/segments/{id}` (`$mcpSegmentWriteRoutes`) live under `/mcp/` so core's `/segments/{id}` never takes them; core's own new/edit only check `lead:lists:viewown`, so `SegmentWriter` checks `lead:lists:create` / editown / editother itself (Controller/Api/SegmentWriteApiController.php:13, Service/Segment/SegmentWriter.php:17). Edit detaches the entity unless saved, so a dry run never flushes later (SegmentWriter.php edit `finally`).
