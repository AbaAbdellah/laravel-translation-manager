# Changelog

## v2.1.1 (unreleased)

- Validate language files before rebuilding the catalog. Keep existing strings during hydration, prefer JSON on conflicts and reject empty rebuilds.
- Merge concurrent edits by locale, preserve human changes and skip stale AI output. Validate all files before publication and attempt rollback on write failure.
- Honor scanner paths, additional patterns, language definitions and request pacing. Improve Unicode, numeric keys and plural checks.
- Use the configured OpenAI key on fresh installs. Enforce panel permissions on automatic activation and reject missing credentials and mismatched worker tenants.
- Queue scanner and selected-row AI work. Limit overlapping work per tenant and locale. Count each outbound request against the monthly request budget.
- Restore Filament status indicators and reduce queries during scans. Add regression tests for the audit findings.
- Review the [upgrade notes](INSTALLATION.md#upgrading-to-211) before enabling workers.

## v2.1.0

- Added support for Laravel 13 and Filament 5 (Livewire 4), retaining Laravel 12 and Filament 4 (Livewire 3).
- Expanded CI to exercise all four dependency combinations and verify panel registration in fresh Laravel applications.
- Extended the Filament regression tests to cover both resource pages, authorization with real routes, translation editing and default language selection.

## v2.0.0 - 2026-12-18

- Requires Laravel 12.70 or later in the 12.x series and OpenAI PHP for Laravel 0.22. Laravel 11 and older OpenAI PHP releases fall outside the supported dependency range.
- Added a data-preserving migration for the original package schema and Composer autoloading for seeders.
- Removed the global queue purge, fixed batch pagination and retries, and made incomplete translation results visible in progress data.
- Added an explicit Filament panel plugin and required Laravel gates for sensitive operations.
- Preserved unmanaged JSON keys on export and existing settings when reseeding languages.
- Added regression tests and CI for fresh installs and supported dependency combinations.

All notable changes to `laravel-translation-manager` will be documented in this file.

## v1.1.0 - 2026-12-17

### Added
- Tenant-aware OpenAI rate limiting (per-tenant cooldown keys)
- Per-tenant monthly token usage tracking and plan-based caps
- Central-cache writes for token counters while tenancy is initialized
- Support for `openai-php/laravel` `^0.22`

### Changed
- Filament 4 resource, form and table fixes
- Translation scanner/export and observer cache handling improvements

## v1.0.0 - 2026-02-11

### Initial Release

#### Features
- ✅ Database-backed translation storage with JSON column architecture
- ✅ AI-powered translation via OpenAI GPT-4o-mini
- ✅ Complete Filament admin panel integration
  - Language management resource
  - Translation management resource
  - Bulk AI translation action
- ✅ Queue-based batch translation processing
- ✅ 44 predefined world languages ready to activate
- ✅ Codebase scanner for automatic translation key discovery
  - Vue i18n support (`$t('key')`)
  - Laravel helper support (`__('key')`)
  - Blade directive support (`@lang('key')`)
- ✅ Translation scope organization (global, admin, auth, validation)
- ✅ Rate limiting for OpenAI API calls
- ✅ Observer pattern for automatic cache management
- ✅ Export/import JSON translation files
- ✅ Artisan commands for translation management

#### Technical Details
- **Architecture**: JSON column per translation key (not pivot table)
- **Database**: Two tables - `languages` and `translations`
- **Benefits**: 67% fewer database rows, single-query performance
- **Namespace**: `AbaAbdellah\TranslationManager`
- **Service Provider**: Auto-discovery for Laravel 11+

#### Commands
- `php artisan translation-manager:install` - Install and setup package
- `php artisan translate:scan` - Scan codebase for translation keys
- `php artisan translate:ai {lang} [--all] [--force]` - AI translate missing keys

#### Configuration
- OpenAI model, temperature, max_tokens
- Queue connection and batch size
- Rate limiting settings
- Scanner paths and patterns
- Predefined languages list
- Translation scopes

#### Documentation
- Complete installation guide (INSTALLATION.md)
- Package architecture explanation (README.md)
- Development status tracker (PACKAGE_STATUS.md)

### Breaking Changes
None - Initial release

### Known Issues
None

### Roadmap
- [ ] Add import from Laravel lang files
- [ ] Add export to PO/POT format
- [ ] Add translation memory feature
- [ ] Add batch edit in Filament
- [ ] Add translation statistics dashboard
- [ ] Add support for plural forms
- [ ] Add context support for ambiguous translations
- [ ] Add glossary/terminology management
- [ ] Add translation versioning/history
- [ ] Add automated testing suite

---

## Release Process

### Version Numbering
This package follows [Semantic Versioning](https://semver.org/):
- MAJOR version for incompatible API changes
- MINOR version for backwards-compatible functionality additions
- PATCH version for backwards-compatible bug fixes

### How to Release

Follow [the release checklist](GITHUB_PUBLISH.md). Composer uses Git tags for the package version. GitHub Actions validates the checkout. Packagist registration and notification require separate configuration.
