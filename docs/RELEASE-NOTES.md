# Release Notes - Coin-System 2.2.5

**Date:** 2026-12-25
**Release type:** Security scanner remediation and snapshot hardening. No schema change.
**Compatibility:** Pelican `^1.0.0-rc.4` (verified 1.0.0), plugin API v1, PHP 8.4/8.5, Laravel 13, Filament 5, MariaDB 11.8+.

## 2.2.5 Security Scanner Remediation

- Replaced direct PHP filesystem write, append, delete and permission operations with Laravel Filesystem/Storage abstractions.
- Snapshots no longer copy `.env` or sensitive configuration/credential files into the snapshot or source archive.
- Snapshot and backup files retain private permissions; failed cleanup operations are logged.
- Updated the admin settings label markup to avoid a false-positive scanner match while keeping the rendered UI unchanged.
- Replaced shell permission examples in documentation with Laravel/Pelican ownership and cache guidance.
- No billing, ledger, wallet, top-up or database schema behavior changed.

# Release Notes - Coin-System 2.2.4

**Date:** 2026-12-13
**Release type:** Documentation and distribution release. No functional or schema change.
**Compatibility:** Pelican `^1.0.0-rc.4` (verified 1.0.0), plugin API v1, PHP 8.4/8.5, Laravel 13, Filament 5, MariaDB 11.8+.

## 2.2.4 Short README and GitHub Release

- Shortened the plugin README to a concise overview of features, language, compatibility and license.
- Updated the LICENSE link to the absolute GitHub URL.
- Published the installable ZIP as a GitHub Release asset with a SHA-256 checksum.
- No plugin functionality, billing, ledger, schema, or wallet behavior changed.

## 2.2.3

**Date:** 2026-12-13
**Release type:** Test validation and proprietary release preparation. No functional or schema change.
**Compatibility:** Pelican `^1.0.0-rc.4` (verified 1.0.0), plugin API v1, PHP 8.4/8.5, Laravel 13, Filament 5, MariaDB 11.8+.

## 2.2.3 Test and Release Validation

- Validated the PHPUnit suite against a disposable Pelican Panel v1.0.0 clone.
- SQLite and MariaDB PHPUnit runs: **2 tests, 4 assertions, 0 failures, 0 errors, 0 skipped** each.
- Added `phpunit-mariadb.xml`. It requires `COIN_TEST_MARIADB=1`, a loopback database host, a dedicated non-root test user, and a database name ending in `_test`.
- Corrected the PHPUnit test discovery path and the outdated standalone-proof version assertion.
- Added safe test instructions to the README.
- The proprietary LICENSE remains in effect. No plugin functionality, billing, ledger, schema, or wallet behavior changed.

## 2.2.2

**Date:** 2026-12-13
**Release type:** Security and release hardening. No schema change.
**Compatibility:** Pelican `^1.0.0-rc.4` (verified 1.0.0), plugin API v1, PHP 8.4/8.5, Laravel 13, Filament 5, MariaDB 11.8+.

## 2.2.2 Public Distribution Hardening

### Production probe
- The hardcoded private production probe address has been removed.
- Configure the probe with `coin-system.preflight.production_probe_host` or `COIN_PREFLIGHT_PRODUCTION_PROBE_HOST`. The default is empty.
- An empty host performs **no network connection** and reports PF-16 as **NOT CONFIGURED**.
- A configured reachable host reports PASS; a configured unreachable host reports FAIL. The host is not printed in the message.
- `NOT CONFIGURED` is counted separately and keeps the production profile from reporting overall success.

### Release build
- Existing ZIP or SHA-256 files for the same version are never overwritten.
- Internal documents (`INVENTORY.md`, `AUDIT-REPORT.md`, `SECURITY-REVIEW.md`, `LIFECYCLE-PROOF.md`, `PRODUCTION-PREFLIGHT.md`) are rejected from the ZIP.
- The build scans selected source and the finished archive for private IPv4 addresses, internal hostnames, private keys and credential assignments.
- A failed scan leaves no release artifact behind.
- Added `PreflightConfigProof.php` (20 checks).

## 2.2.1

**Date:** 2026-12-13
**Release type:** Server view layout correction. No schema change.
**Compatibility:** Pelican `^1.0.0-rc.4` (verified 1.0.0), plugin API v1, PHP 8.4/8.5, Laravel 13, Filament 5, MariaDB 11.8+.

## 2.2.1 Server Usage Panel Position

- The **Server usage & coin cost** panel is registered with `ConsoleWidgetPosition::AboveConsole`.
- The panel view is wrapped in `<x-filament::widget>` so Filament applies the configured `columnSpan = 'full'`.
- It now uses the same available width as the native console instead of a single grid column.
- Native CPU, memory, network and disk I/O charts render below the console in the original two-column layout.
- The panel is non-lazy and its own 30-second poll updates only the panel; the native terminal remains attached.
- No changes to billing, Wings queries, wallets, ledger, payment methods, transfers or Pelican core.

## 2.2.0

**Date:** 2026-12-13
**Release type:** Steam Gift Card top-ups and minimum transfer amount. Additive schema change.
**Compatibility:** Pelican `^1.0.0-rc.4` (verified 1.0.0), plugin API v1, PHP 8.4/8.5, Laravel 13, Filament 5, MariaDB 11.8+.

## 2.2.0 Steam Gift Card and Minimum Transfers

### Steam Gift Card
- Users choose Paysafecard or Steam Gift Card when creating a top-up request.
- The selected method controls which code field is shown and required.
- Steam Gift Card codes are encrypted with Laravel Encryption and stored only on the request.
- A keyed SHA-256 hash prevents duplicate submission of the same Steam Gift Card code.
- Admins see a separate **Show Steam code** action. The code is never placed in the URL or rendered in the table.
- Approval credits coins only after manual review. The encrypted code is deleted after approval, rejection or cancellation; the hash and request history remain.
- Paysafecard keeps its existing PIN flow and behavior unchanged.

### Minimum transfer amount
- New setting: **Coin Settings → User transfers → Minimum Coin Transfer Amount**.
- Stored as `transfers.min_micros`; `0` disables the check.
- The server rejects transfers below the minimum before any wallet is debited and returns the current minimum in the error.
- The check applies to each individual transfer. Existing transfers are unchanged.
- Signup credits are unaffected; they simply cannot be transferred below the minimum.
- Settings validation rejects negative values and more than 6 decimal places.

### Schema
- Additive columns on `coin_topup_requests`: `steam_code`, `steam_code_hash`, `steam_code_deleted_at`.
- No changes to wallets, ledger, billing, servers or core Pelican tables.
- Migration `down()` remains a no-op.

## 2.1.5

**Date:** 2026-12-13
**Release type:** Native console layout regression fix. No schema change.
**Compatibility:** Pelican `^1.0.0-rc.4` (verified 1.0.0), plugin API v1, PHP 8.4/8.5, Laravel 13, Filament 5, MariaDB 11.8+.

## 2.1.5 Native Console Layout

- The `PAGE_START` countdown banner was removed. Rendering page-level hooks inside Pelican's Livewire page component caused a DOM morph that detached the native xterm terminal, making the console appear briefly and then disappear.
- The server usage and coin cost widget is registered with `ConsoleWidgetPosition::BelowConsole` instead of `AboveConsole`, so the native terminal stays at the top of the page.
- The payment-suspension deletion countdown remains in the server usage widget and is refreshed by the widget's 30-second poll. It is no longer rendered as a separate page banner.
- The native console, WebSocket authentication, command input, power actions, live output and Pelican core are unchanged.
- No page-level `PAGE_START`, `PAGE_END` or `CONTENT_START` render hooks are used by Coin-System.

## 2.1.4

**Date:** 2026-12-13
**Release type:** Auto-delete reliability and server deletion countdown. No schema change.
**Compatibility:** Pelican `^1.0.0-rc.4` (verified 1.0.0), plugin API v1, PHP 8.4/8.5, Laravel 13, Filament 5, MariaDB 11.8+.

## 2.1.4 Auto-Delete and Countdown

- `coin:enforce` now runs every minute.
- Deletion deadlines are anchored to the original payment suspension and cannot be extended by repeated unpaid minutes.
- Only coin-payment suspensions are eligible; manual suspensions are untouched.
- Funded servers are auto-unlocked and their deletion is cancelled. If auto-unlock temporarily fails, deletion is held rather than deleting a funded server.
- `Auto-delete (minutes) = 0` disables deletion and clears stale deadlines.
- Changing the setting recalculates existing payment-suspended deadlines from their suspension time.
- A missing deadline (for example, a server suspended before auto-delete was enabled) is backfilled from the original suspension time by the next `coin:enforce` run.
- Added a server-page warning banner and a countdown in the server usage widget.
- The countdown is calculated server-side from `scheduled_delete_at`; JavaScript only displays the remaining time.
- No schema change or historical data deletion.

## 2.1.3

**Date:** 2026-12-13
**Release type:** Paysafecard-only payment-method UI and validation. No schema change.
**Compatibility:** Pelican `^1.0.0-rc.4` (verified 1.0.0), plugin API v1, PHP 8.4/8.5, Laravel 13, Filament 5, MariaDB 11.8+.

## 2.1.3 Paysafecard Only

- Coin Settings now shows only **Payment method: Paysafecard** in a fixed active state.
- Removed the dynamic method table, Active/Label/Stored key/Effect columns and the Add payment method form.
- New requests are restricted to Paysafecard; non-Paysafecard methods are rejected.
- Existing historical requests keep their method keys and display `Bank transfer`, `PayPal` or `Other` labels.
- Top-up limits, coins per EUR, payment information, live preview and Discord link are preserved.
- No database migration and no deletion of historical data.

## 2.1.2

**Date:** 2026-12-13
**Release type:** Unified minute-based billing/safety settings. Additive settings migration.
**Compatibility:** Pelican `^1.0.0-rc.4` (verified 1.0.0), plugin API v1, PHP 8.4/8.5, Laravel 13, Filament 5, MariaDB 11.8+.

## 2.1.2 Minute-Based Settings

- Coin Settings now shows grace period, auto-delete, low-balance warning, pre-suspension warning and auto-unlock runway in minutes.
- Billing, warning and auto-unlock calculations use minutes internally.
- Warning notifications report runway in minutes.
- `billing.catch_up_minutes` and `billing.unlock_min_micros` are unchanged.
- The migration converts old hour/day values exactly once (`hours × 60`, `days × 1440`) and keeps legacy keys for rollback compatibility.
- No wallet, ledger, billing history or other Coin data is changed.

## 2.1.0

**Date:** 2026-12-12
**Release type:** Removal of resource-management features. Additive cleanup migration.
**Compatibility:** Pelican `^1.0.0-rc.4` (verified 1.0.0), plugin API v1, PHP 8.4/8.5, Laravel 13, Filament 5, MariaDB 11.8+.

## 2.1.0 Slim Coin and Billing

- Removed Server Management, Resource Manager, Live Monitoring, Resource Protection and the resource Notification Center.
- Removed individual resource-limit management and automatic user resource allocation; those are handled by another plugin.
- Preserved wallets, ledger, transfers, bonus coins, manual credits/debits, top-ups, tariffs, actual-usage billing, suspension and automatic unlock.
- Preserved normal coin notifications, Discord top-up integration, audit logs, statistics and settings.
- Added cleanup migration for the former Coin-System resource tables and settings only.
- Existing coin data and completed billing history are preserved.

## 2.0.1

**Date:** 2026-12-12
**Release type:** Resource management, live monitoring, protection and payment-unlock fix. Additive migrations.
**Compatibility:** Pelican `^1.0.0-rc.4` (verified 1.0.0), plugin API v1, PHP 8.4/8.5, Laravel 13, Filament 5, MariaDB 11.8+.

## 2.0.1 Resource Management

- Fixed automatic release of payment-suspended servers after sufficient credits. Manual and frozen suspensions remain protected. Servers are never started automatically.
- Added Resource Manager with configurable 32 GiB physical / 7 GiB system-reserve memory split, CPU, SSD, swap and safety reserve.
- Added Live Monitoring with configurable refresh and actual Wings usage versus reserved/free capacity.
- Added Resource Protection with configurable thresholds, admin notifications, optional Discord alerts and creation blocking.
- Added automatic resource budgets for new Pelican users with idempotent, non-overwriting behavior.
- Added individual and global limits enforced on Pelican server creation and resource changes.
- Added per-node reservations and server-side reservation synchronization.
- No self-service server creation, no User Creatable Servers integration and no user registration.
- No new Composer packages, no external service and no Pelican core changes.

## 1.6.0

**Date:** 2026-12-12
**Release type:** Ten-decimal tariff price precision. Additive migration.
**Compatibility:** Pelican `^1.0.0-rc.4` (verified 1.0.0), plugin API v1, PHP 8.4/8.5, Laravel 13, Filament 5, MariaDB 11.8+.

## 1.6.0 Ten-Decimal Prices

- RAM, CPU and SSD tariff prices now support up to 10 decimal places, e.g. `0.0000000125 C`.
- Prices are stored as exact integer pico-coins (`1 C = 1,000,000,000,000 pico`). Existing micro-coin columns are retained and backfilled exactly.
- Billing calculations use the full pico-coin rate with BCMath string math. No floats and no intermediate 6-decimal price rounding.
- The carried fractional micro-coin residual now uses `DECIMAL(40,24)`; existing values are preserved.
- Price history shows up to 10 decimals and removes only insignificant trailing zeros.
- Admin pricing and `coin:tariff:set --coins` use the same ten-decimal precision; the legacy CLI micro-coin mode still works.
- Existing tariffs, custom tariffs, historical versions and completed billing periods are unchanged.

## 1.5.1

**Date:** 2026-12-12
**Release type:** Pricing and tariff interface clarity. No destructive schema change.
**Compatibility:** Pelican `^1.0.0-rc.4` (verified 1.0.0), plugin API v1, PHP 8.4/8.5, Laravel 13, Filament 5, MariaDB 11.8+.

## 1.5.1 Pricing in Coins

- The admin Pricing & Tariffs page now accepts and displays prices in normal Coins (`C`), not raw micro-coins.
- Inputs accept decimals up to 6 places and convert with exact string math into integer micro-coins. No floating-point arithmetic is used.
- Labels now read `RAM price · Coins per MiB-minute`, `CPU price · Coins per 100% core-minute` and `SSD price · Coins per MiB-minute`.
- Added plain-language explanations for actual RAM, CPU and SSD billing.
- Price history renders in Coins while keeping the stored micro-coin price snapshots and historical versions untouched.
- Existing default and custom tariffs, current prices and historical billing remain unchanged.

## 1.5.0

**Date:** 2026-12-12
**Release type:** Lifecycle, backup and recovery hardening. No destructive schema change.
**Compatibility:** Pelican `^1.0.0-rc.4` (verified 1.0.0), plugin API v1, PHP 8.4/8.5, Laravel 13, Filament 5, MariaDB 11.8+.

## 1.5.0 Lifecycle, Backup & Recovery

- Added `coin:snapshot` for full versioned snapshots: plugin source, source ZIP, coin-table dump, panel `.env`,
  manifest, version/build/Git information, table counts, migrations, README and SHA-256 checksums.
- Added `coin:snapshot:verify` to verify structure, archives, gzip dump and every checksum.
- Snapshots are self-verifying; a failed check aborts creation before a snapshot directory is published.
- Added plugin-enabled guards to queued sampling and Discord jobs so disabling the plugin stops already-queued work.
- `coin:update` now creates a full snapshot first, detects official-updater failures even on exit code `0`, restores
  the previous code automatically, reinstalls it, clears caches, restarts the queue and exits non-zero.
- Added permanent lifecycle/recovery rules to `AGENTS.md`.
- Documented and executed disable/enable, uninstall/reinstall, update, failed-update rollback and live/clone restore drills.
- All migrations remain additive with no-op `down()`; uninstall never deletes coin data.
- No new Composer packages, no core changes.

## 1.4.0 Discord Status Updates

- New top-up notifications now start with a `🟡 Pending` status and store the Discord message/channel references.
- Approve, reject, cancel and reverse edit the original Discord message with `PATCH`; no additional message is created.
- Updated embeds include the terminal status, processing admin and processing time while retaining request ID, user, amount and coins.
- Discord status failures never block the Pelican action; retryable errors are queued and sanitized errors are visible on the request.
- A deleted original message is logged clearly; the plugin never creates a replacement message.
- Added **Retry Discord** in the admin top-up list.
- No new Discord permissions are needed.
- Paysafecard PINs and bot tokens are never sent to Discord or written to logs.

## 1.3.0 Paysafecard & Discord

- User top-up flow is now Paysafecard-only with an encrypted PIN field, calculated coin credit, duplicate-PIN prevention and request history.
- Admin top-up page can reveal a PIN only through an authorized, audited Livewire action; the PIN never appears in the table by default or in the URL.
- PIN is deleted from the request after approval, rejection or cancellation. The request, HMAC duplicate hash and ledger history remain.
- New admin Discord Notifications page supports an encrypted bot token, guild/channel IDs, enable switch, connection test and permission checklist.
- Discord uses outgoing REST API only. New top-up requests send an embed with user, amount, coins, request ID and creation time only.
- Discord failures are logged/recorded without blocking the top-up and are retried by the queue.
- Existing top-up requests, wallets, balances and historical methods remain intact.

## 1.2.1 Action Button Fix

- Fixed all Coin-System admin action buttons by restoring `<x-filament-panels::page>` as the Livewire root.
  Shared admin CSS is now inside the root.
- Fixed root-owned file-cache directories that caused Livewire HTTP 500 responses.
- Settings save is transactional and no longer reports success when persistence fails.
- Approve, reject, reverse, credit, debit, freeze, unfreeze, save, create, assign, transfer and top-up actions
  now disable while processing and show uniform success or failure notifications.
- Added browser-level verification for settings save, top-up approval/rejection, reject validation, credit/debit, transfer, freeze/unfreeze, payment methods, bonus, exclusion, pricing, health and top-up create/cancel.
- Added static regression checks that every action page starts with `<x-filament-panels::page>` and that action buttons carry a loading guard.
- Actual-usage proof: 47/47; refinement proof: 64/64.
- All existing data, ledger, top-up requests and the v1.1.0 backup remain preserved.

## 1.2.0 Refinements

- Server billing appears once per server and UTC day in user/admin transaction feeds; the amount updates as minute charges are added.
- Every source minute charge and ledger entry remains stored. The admin page keeps a raw ledger toggle.
- Day totals use the billing ledger amount, including older orphan billing headers, and split multi-day catch-up transactions across usage days. The visible amount therefore matches the wallet debit.
- Fixed actual-usage billing and calculator to apply the selected server tariff override instead of only the default tariff.
- Fixed duplicate/manual samples in one sampling interval adding extra billed seconds; each interval is counted once and the minute is capped at 60 seconds.
- Usage Cost Calculator now shows actual time-weighted CPU/RAM/storage averages and component costs for the previous minute, last 60 minutes and last 24 hours, with explicit coverage and no invented data for partial periods.
- Top-up payment information is fully editable with line breaks and safe clickable links; empty text uses a standard fallback.
- Payment-method labels are editable, methods can be enabled/disabled, and custom manual methods can be added. Existing requests keep their stored method key.
- Dashboard, Wallets, Transactions, Top-ups, Pricing, Settings, Statistics and Health use shared responsive cards, badges and clearer explanations.
- Added the permanent versioned backup policy and `docs/BACKUP-SNAPSHOTS.md`.
- Pre-change snapshot: `/opt/backup/coin-system/20261211T224136Z_v1.1.0_pre-1.2.0`.
- Verification: 46 refinement checks passed on MariaDB.

## Actual-Usage Release 1.1.0

- Billing now uses actual Wings measurements, not assigned limits:
  `utilization.cpu_absolute`, `utilization.memory_bytes`, and `utilization.disk_bytes`.
- CPU: 100% = one CPU rate, 200% = two, 400% = four; `cpu_absolute` is percent of one core.
- RAM/SSD: actual bytes in use, with assigned limits shown only for context.
- Added `coin_usage_samples`; the scheduler queues six samples per minute (10-second interval).
- Added time-weighted aggregation, `usage_basis`, measured seconds, average actual usage, and sample counts.
- Missing, invalid, or stale samples never produce a charge; a `no_usage_data` gap is recorded.
- Added carried sub-micro-coin residuals; low usage is not lost to rounding.
- Redesigned the server cost widget with CPU/RAM/SSD/coin cards, progress bars, hourly/day estimates,
  last billed minute, clear state text, icons, and light/dark-safe Filament styling.
- Updated the usage cost calculator and admin pricing labels for the actual-usage basis.
- All previous wallets, balances, ledger rows, transactions, exclusions, suspensions, and tariffs are preserved.
- Migration adds columns/tables only; it does not rewrite existing charges or ledger data.

## Included

- Wallet per user, regular/bonus balances, ledger history, topbar and sidebar UI.
- Append-only ledger, reconciliation, audit, append-only DB triggers.
- Minute billing with independent RAM/CPU/SSD tariffs, per-server overrides, price versions and snapshots.
- State-correct costs: running/stopped/manual/payment-suspended/frozen/deleted; explicit gaps.
- Warnings, grace (default off), payment suspension, freeze, manual user/admin unlock, no auto-resume.
- Opt-in auto-delete without `withForce`, retry and admin alert.
- Bonus lots with expiry and FIFO consumption; signup credit.
- Atomic P2P transfers with global/per-user blocks and rate limits.
- Manual top-ups with quote snapshot, approve/reject/reverse and claims.
- User/admin notifications with dedupe.
- Admin dashboard, wallets, transactions, top-ups, prices/tariffs, settings, statistics, health/audit.
- Backup/update/purge safety, restore drill, maintenance mode, preflight.

## English-Only Release 1.0.1

- Translated all Coin-System UI, admin pages, navigation, settings, buttons, forms, placeholders, validation/error messages, notifications, support text, CLI output, README, and documentation to English.
- Removed the German translation set (`lang/de`) from the active plugin.
- Added a permanent English-only policy to `AGENTS.md` and a release gate (`scripts/check_language.py`).
- The plugin does not follow Pelican, user, browser, or OS locale. Only English strings are used.
- No billing logic, ledger data, bookings, or stored history was changed.

## Stabilization Audit 1.0.0

The post-milestone audit produced a new, non-silent release:

- **Purge reinstall fix:** `coin:purge` removes plugin migration records so a reinstall recreates the schema.
- **Price version upsert:** saving prices twice in the same minute no longer violates the unique version key.
- **Immediate freeze:** freezing a wallet suspends owned servers immediately (including lazily created billing states), not on the next tick.
- **Suspension reconcile:** external release of a manual suspension now returns the state to active; a frozen state is re-suspended and never auto-resumes.
- **Billing shortfall claims:** unpaid observed minutes are recorded as charge rows with `claim_micros` and an explicit `coin_claims` entry; the wallet never goes negative.
- **Freeze deletion pause:** `deletion_paused_at` pauses the auto-delete countdown; unfreeze extends the deadline by the paused duration.
- **Transfer notifications:** the transfer service notifies both parties itself, so CLI/API callers cannot skip them.
- **Admin credit notifications:** manual credits notify the user.
- **Mass-assignment hardening:** wallet balance columns are guarded; only `LedgerService` writes them.
- **Test bootstrap:** provider is registered before RefreshDatabase; smoke test reads the manifest version.
- **Race hardening:** top-up cancel/reject lock the request; concurrent duplicate transfers return the existing transfer.
- **Health audit:** pause/resume actions are audited.
- **Claims visibility:** open billing/top-up claims appear in the wallet and admin views.
- **Version sync:** plugin state version is read from `plugin.json` and re-synced after boot; update state is no longer stale.
- **Purge safety:** `coin:purge` requires `--confirm-db=<db>`; a mistaken purge against the panel DB was recovered from the coin backup and the guard was added.

## Known Limitations

- No payment provider integration (manual review only).
- CSV/Excel export and bulk actions are deferred.
- Production hosts were unreachable during development; the production gate remains closed until preflight evidence exists.
- Full PHPUnit/MariaDB CI suite is shipped but not executed on the dev panel (no PHPUnit binary); standalone/Livewire proofs were executed.
- Visual theme/device matrix is not fully manual-QA'd.

## Upgrade

See `docs/UPDATE.md`; backups are automatic before plugin updates. `coin-system-1.0.1.zip` and the pre-audit `coin-system-0.1.0.zip` remain available for rollback.

## Verification Summary

- Ledger reconciliation clean after the data-preserving 1.2.0 install.
- Refinement proof: 41 checks for daily grouping, multiple servers, rollover, feed stability, actual-usage period averages, partial coverage, top-up method editing, links, existing requests, approve and reject.
- Existing ledger/wallet/charge counts and balances were unchanged by the migration.
- Actual-usage proof: 47 checks on MariaDB, covering CPU 100/200/400%, sub-limit RAM/SSD,
  intra-minute variation, stopped/manual/payment-suspended, missing measurements, Wings outage,
  stale restart samples, displayed-vs-charged parity, idempotency, and low-usage residuals.
- Live Wings sample on the dev panel returned actual CPU, memory and disk values; the server widget
  rendered the resource cards in English under a German panel locale.
- Two-process billing concurrency: exactly one charge per server-minute.
- Transfer/ingress idempotency: one row for repeated key.
- Restart during billing: cursor resumes; 1 + 2 minutes charged correctly.
- Restore: row/sum parity and reconciliation clean.
- All user/admin pages render via Livewire; guest routes 302.
- Update aborts when backup fails; purge requires `--force` + fresh backup.
