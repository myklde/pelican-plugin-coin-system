# Changelog

All notable changes to Coin-System are documented in this file.

## 2.2.16 - 2026-12-27

Compiled Blade view cache invalidation fix for installs and upgrades.

### Fixed
- Clears only Coin-System's own compiled Blade views during plugin install/update (via the plugin seeder) and when the installed build fingerprint changes, so stale templates from older versions cannot survive ZIP timestamp preservation.
- Prevents the legacy `$topupCurrencySymbol` compiled settings view from being reused after upgrading from Coin-System 2.2.5 or earlier without manual `optimize:clear`.
- Keeps unrelated application compiled views, caches, customer data and billing behavior untouched; billing remains disabled by default.

## 2.2.15 - 2026-12-27

Admin settings view hotfix.

### Fixed
- Kept the admin settings page on the centralized `currency.symbol` setting and immutable config default, with explicit view data for the configured currency name, symbol and decimal places.
- Added regression coverage rendering the full admin settings page, checking every settings section and verifying that the obsolete `$topupCurrencySymbol` variable is absent and all Blade variables are defined.
- No schema, migration, billing, wallet, ledger or top-up data changes. Billing remains disabled by default.

## 2.2.14 - 2026-12-26

Marketplace compliance fix for backup streaming.

### Changed
- Replaced direct `fwrite()` streaming in `DatabaseBackupService` with chunked Laravel `File::append()` and zlib chunk compression for gzip archives.
- Preserved streaming memory efficiency, gzip compression, checksums, atomic private temporary handling, cleanup, retention and backup/snapshot behavior.
- Added compliance-scan coverage for `fwrite`, `fputs` and `gzwrite`; no other functional behavior changed.

## 2.2.13 - 2026-12-26

Version carryover release.

### Changed
- Re-released the fully implemented and tested 2.2.12 codebase as version 2.2.13.
- No functional, schema, database, billing, wallet, ledger, top-up or transfer changes.

## 2.2.12 - 2026-12-26

Top-up page cleanup and Marketplace compliance.

### Changed
- Removed the payment-arrangement helper text below the optional message field while keeping the neutral placeholder, label and submission workflow.
- Replaced direct filesystem mutations in backup and snapshot services with Laravel Storage APIs and a private plugin storage disk.
- Moved temporary backup credentials, dump and archive files from system temp storage to the private plugin storage directory.
- Renamed the admin UI label `Support link (optional)` to `Support URL (optional)`; the stored setting key remains unchanged.
- Simplified `CHANGELOG.md` and retained concise release history.

### Security
- Preserved backup/snapshot secret filtering, checksums, retention, cleanup, snapshot verification and source-only rollback safety.
- Explicitly verifies POSIX modes (`0600` files, `0700` directories; `0644` restored plugin files) with `fileperms()` after Storage operations.
- Added a static Marketplace-compliance test and a packaging test ensuring `CHANGELOG.md` is included in release ZIPs.

### Tests
- Added coverage for Storage-backed backup writes, permissions, temporary cleanup, snapshot creation/verification/restore and release packaging compliance.

## 2.2.11 - 2026-12-26

Top-up page improvements.

- Added optional admin-configured `topup.information` text shown above the top-up form as escaped multiline plain text.
- Updated the optional message placeholder to neutral wording while preserving the label and submission flow.

## 2.2.10 - 2026-12-26

Documentation update.

- Replaced `README.md` with a concise Plugin Manager preview; detailed documentation remains under `docs/`.

## 2.2.9 - 2026-12-26

Administrator self-rejection.

- Allowed administrators with `reject coinTopupRequest` to reject their own pending top-up requests while preserving permission, validation and no-credit rules.
- Kept self-reversal blocked and self-approval enabled.

## 2.2.8 - 2026-12-26

Self-review error clarification.

- Made self-rejection and self-reversal errors action-specific; removed the misleading generic review message.
- Added real Filament/Livewire admin-page regression coverage.

## 2.2.7 - 2026-12-26

Administrator self-approval.

- Allowed administrators with `approve coinTopupRequest` to approve their own pending top-up requests with permission checks, ledger idempotency and audit fields preserved.

## 2.2.6 - 2026-12-26

Marketplace security and compatibility release.

- Replaced legacy payment credential top-ups with manual coin top-up requests and removed obsolete credential columns.
- Disabled billing by default for fresh installs and upgrades; administrators must explicitly enable it.
- Added granular administrator permissions, snapshot/backup hardening, secret exclusions and upgrade-safety improvements.

## 2.2.4 - 2026-12-13

Documentation and distribution release.

- Shortened README; no runtime, schema or billing behavior changed.

## 2.2.3 / 2.2.2 / 2.2.1 - 2026-12-13

Release hardening and test/validation updates.

- Added MariaDB test harness, production probe configuration removal, packaged-document filtering and server usage panel layout corrections.

## 2.2.0 - 2026-12-13

Transfers and tariff precision update.

- Added minimum transfer amount and Steam gift-card handling; later removed all payment credential features in 2.2.6.
- Added exact pico-coin tariff price storage.

## 2.1.x - 2026-12-12 to 2026-12-13

UI and billing refinements.

- Added server usage/cost display, auto-delete countdown, payment method UI refinements and English-only UI.

## 2.0.x / 1.x / 0.1.0 - 2026-12-10 to 2026-12-12

Initial plugin platform and feature releases.

- Added wallets, append-only ledger, transfers, manual top-ups, billing, tariffs, admin pages, permissions, backups/snapshots and initial release packaging.

## License

Coin-System is proprietary software. See `LICENSE` for the full terms.
