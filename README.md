# BookStack API Read-only

[Русский](README.ru.md)

Restrict individual BookStack API tokens to read operations (GET and HEAD) directly in the native token creation and editing forms. Designed for service integrations such as enterprise search, documentation indexing and AI assistants that need to read data without using their API credentials to modify it.

## Why this module exists

We developed this module while integrating BookStack with an internal AI-powered knowledge search system. The connector needed to index documentation and read user, role and permission information. Some of these API operations require broader account permissions than reading documentation alone.

The integration did not need to modify BookStack. However, an API token normally inherits the permissions of its account, including write capabilities.

This module adds a separate restriction to each token: a service integration can use a read-only token even when its dedicated account needs broader permissions for reading administrative metadata. For example, two integrations can use separate read-only tokens, while a trusted administrator can retain a normal token for maintenance.

The same approach is useful for backups, reporting, data synchronization and other integrations that only need to retrieve information. It does not replace permission checks in external search systems or AI assistants.

## Features

- A **Read-only** checkbox in the native token creation and editing forms, off by default for new tokens.
- A read-only indicator next to restricted tokens in the native list.
- The same token management permissions as BookStack: token owners and users authorized by BookStack to manage a token can change its restriction.
- Server-side enforcement for the native API middleware group, including HTTP method overrides. Restricted write requests reaching this middleware return HTTP 403 with `BookStack API Read-only: This API token is read-only.` Unmatched routes may return 404/405 first.
- English and Russian, based on the current interface language, with English fallback. The API error is always in English.
- No core file edits, database migrations, external dependencies, separate service or new public API endpoints.

## Screenshots

**Read-only token configuration**

![Read-only API token configuration](screenshots/en/token-edit.png)

**API token list**

![API token list with a read-only indicator](screenshots/en/token-list.png)

## Requirements

BookStack with Theme System Modules support and an active theme. Reviewed against BookStack 26.12.1; version 1.0.0 has passed live HTTP read/write smoke checks on that version (see below). Run the live acceptance checklist on your own test instance and verify compatibility before using privileged tokens, including after any upgrade.

## Install or update

Back up the active theme and database. See [Applying themes and hacks](https://www.bookstackapp.com/hacks/applying/). From the BookStack application directory, as the application user, install the named release asset (not GitHub's automatically generated source archive):

```sh
php artisan bookstack:install-module https://github.com/Maxima-Pridex/bookstack-api-readonly/releases/latest/download/bookstack-api-readonly.zip
```

Or install a downloaded ZIP:

```sh
php artisan bookstack:install-module /path/to/bookstack-api-readonly.zip
```

For LinuxServer.io Docker (adapt paths and names if needed):

```sh
docker cp bookstack-api-readonly.zip bookstack:/tmp/bookstack-api-readonly.zip
docker exec -it -u abc -w /app/www bookstack php artisan bookstack:install-module /tmp/bookstack-api-readonly.zip
```

Choose **Replace existing module** when updating. If needed, clear compiled views and route cache (`php artisan view:clear`, `php artisan route:clear`). Refresh persistent PHP workers if applicable. Restrictions set in 1.0.0-beta.1 are retained; its separate settings block and web endpoint have been removed.

## Usage

Open Settings → Users → select a user → API Tokens, or My Account → Authentication. Create or edit a token, select **Read-only**, then save. New tokens are unrestricted unless the checkbox is selected. Existing restrictions are preserved when the module is updated. A token can be renamed without losing its restriction. Use a separate token for each integration.

The module uses the native token controller for authorization, validation and auditing, with a small controller extension to persist the checkbox in the same database transaction as creation or editing. It adds its views via theme hooks and stores restrictions in the existing BookStack settings table using a SHA-256 hash of the canonical token ID. No token secrets are stored by the module. The visual list indicator uses a small CSP-nonce script; the API enforcement does not depend on JavaScript.

## Live verification

Version 1.0.0 was installed and the HTTP read/write behavior was checked on BookStack 26.12.1 with three test tokens:

| Token | GET users and roles | GET/HEAD books | POST, PUT, DELETE |
| --- | --- | --- | --- |
| Administrator, read-only | Allowed | Allowed | Blocked by module (403) |
| Administrator, unrestricted | Allowed | Allowed | Native API behavior |
| Integration account, read-only (without user/role management permissions) | Denied (403) | Allowed | Blocked by module (403) |

Method-override attempts were also checked: write requests using restricted tokens were blocked by the module, while unrestricted tokens retained native behavior. Routes not supported by BookStack may return 404/405 before reaching the middleware.

Example response to a blocked write:

```json
{
  "error": {
    "message": "BookStack API Read-only: This API token is read-only.",
    "code": 403
  }
}
```

These smoke checks used intentionally invalid write payloads and nonexistent IDs to avoid changing production records. They demonstrate the behavior above, not a complete security audit or the full live acceptance checklist. Test valid mutations only in a disposable instance with synthetic data (see [tests/integration.md](tests/integration.md)).

## Security and limitations

This module restricts a token, not its underlying user account or the user's permission to read data. Anyone who can manage a token through the native interface can remove its restriction or create another unrestricted token. For privileged service integrations, deny interactive access to the service account, control all of its tokens and ensure nobody untrusted can manage them or elevate their privileges. Do not rely on this module to protect against a user who controls the privileged account itself.

Native API permissions still apply. Read access may expose confidential content and administrative metadata. This module is not a document-level ACL implementation for external indexes, and method filtering does not guarantee that every GET endpoint is side-effect-free. Review any custom API routes and native changes. The middleware covers the native `api` route group; routes outside that group are not covered. The controller extension depends on BookStack's internal controller class and response shape; other customizations replacing the same controller may conflict.

**Removing or disabling the module, switching themes, or losing its middleware can restore API write access to restricted tokens.** Before removal or upgrades, revoke affected privileged tokens or block their access/remove their privileged permissions. Do not restore access until the live security checks pass. An absent restriction setting means unrestricted by design; malformed settings and database errors prevent write requests from proceeding. Configuration/database backups must be protected against accidental loss. Do not use the UI indicator alone as evidence of enforcement.

## Uninstall

First revoke the affected privileged tokens or remove their privileged permissions. Move the installed module folder (normally `bookstack-api-read-only`) out of the active theme's `modules/` directory. Clear view/route caches if required. The native token forms return; restriction records remain in the existing settings table for future reinstalls. No schema changes need to be removed.

## Related modules

- [BookStack DOCX Export](https://github.com/Maxima-Pridex/bookstack-export-docx) — Export pages, chapters and books to Microsoft Word (.docx).
- [BookStack Export Menu](https://github.com/Maxima-Pridex/bookstack-export-menu) — Personalize the native export menu, including format visibility and ordering.
- [BookStack Permalinks](https://github.com/Maxima-Pridex/bookstack-permalinks) — Permanent links to shelves, books, chapters and pages, including link search in the editor.

Each module can be installed independently.

## Development

```sh
php tests/middleware.php
php tests/controller.php
node tests/badges.js
find src lang tests -name '*.php' -exec php -l {} \;
php -l functions.php
python3 scripts/package.py
```

Standalone fixtures exercise the module logic without a full BookStack installation. The live test and acceptance checklist in [tests/integration.md](tests/integration.md) must be run on an isolated test instance before production use. See [RELEASING.md](RELEASING.md) for automatic tagged releases. Tests and build scripts are not included in the installation ZIP.

## License

MIT. This independent module is not affiliated with the BookStack project.
