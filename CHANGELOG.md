# Changelog

## 1.0.0

Release title: Read-only API tokens in native forms

- Add a Read-only checkbox to the native API token creation and editing forms and an indicator to the token list.
- Respect BookStack's native token management authorization instead of introducing a separate administrator-only policy.
- Persist token creation or editing and its restriction in one database transaction.
- Retain restrictions saved by the beta version; remove the separate settings panel and its handler.
- Provide English and Russian interface translations with English fallback.
- Identify the module in HTTP 403 error messages and retain server-side HTTP method override protection.
- Add controller, localization and list indicator regression tests, an acceptance checklist, and automatic tagged release packaging with a SHA-256 checksum.

## 1.0.0-beta.1

- Initial test version with per-token restrictions and server-side HTTP method checks.
