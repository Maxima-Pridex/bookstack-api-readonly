# Releasing

The release workflow follows the DOCX Export module's acceptance process. Normal branch pushes run checks and do not publish a release.

1. Update `bookstack-module.json` to `X.Y.Z` and add a single `## X.Y.Z` section in `CHANGELOG.md` in English. An optional first line `Release title: ...` adds a short release title.
2. If runtime files change, update `scripts/package.py` and the package validation in `scripts/release.py`.
3. Commit and push the source files, then create and push a version tag:

   ```sh
   git tag -a v1.0.0 -m "Release v1.0.0"
   git push origin v1.0.0
   ```

GitHub Actions runs tests, validates the tag and manifest, packages the installation ZIP, creates its SHA-256 checksum and publishes a pre-release with notes from the changelog. GitHub Actions must be enabled and the workflow must be allowed to write repository contents. Existing releases are never overwritten. Do not move or reuse published or failed tags; fix issues in a new patch version.

## Acceptance and promotion

Install using the exact release asset URL, for example:

```sh
php artisan bookstack:install-module https://github.com/Maxima-Pridex/bookstack-api-readonly/releases/download/v1.0.0/bookstack-api-readonly.zip
```

Use a disposable BookStack instance for the live tests in `tests/integration.md`. After acceptance, edit the existing GitHub release, clear **This is a pre-release**, choose **Set as latest release**, and save. No rebuilding or retagging is needed. The latest stable release URL will then point to the accepted ZIP. If acceptance fails, leave it marked as a pre-release and publish a new patch version.

Verify the downloaded release asset against its checksum:

```sh
sha256sum -c bookstack-api-readonly.zip.sha256
```

Never rely on the release workflow's standalone tests alone as proof of production enforcement.
