# Operations Runbook

## Before a larger change

- Create and verify a full snapshot: `php artisan coin:snapshot --label=pre-change --verify`.
- The snapshot includes source, source ZIP, migrations and a gzip-tested coin-table dump; sensitive environment files are excluded.
- Verify with `php artisan coin:snapshot:verify <snapshot-name-or-path>`.
- Record a git snapshot tag and do not overwrite older snapshots. See [BACKUP-SNAPSHOTS.md](BACKUP-SNAPSHOTS.md).

## Daily

- Health page: last run age, queue, failed jobs, unresolved gaps.
- `coin:reconcile` (nightly or manual).
- Backup age (last successful).
- Process the top-up queue.

## Billing lag / no charges

1. `php artisan schedule:list | grep coin` (must include `coin:sample:enqueue` and `coin:bill`).
2. Check cron and `pelican-queue`.
3. `php artisan coin:sample --json`; check `coin_usage_samples` for fresh rows.
4. `php artisan coin:preflight --profile=development`.
5. `php artisan coin:bill --json` (one closed minute).
6. Inspect `coin_billing_runs`, `coin_billing_gaps`, `coin_health_checks`.
7. Do not edit ledger rows; use `coin:wallet:adjust` with reason.

## Node/Wings unreachable

- The affected minute is recorded as `no_usage_data` with no charge; the cursor advances so old usage is never guessed later.
- Check node connectivity from the panel.
- Billing resumes automatically when valid samples return.
- Repeated gaps trigger an admin notification; review the node and queue worker.

## Suspension drift

- `php artisan coin:suspension:reconcile`.
- Payment-suspended server that was externally unsuspended is re-suspended if underfunded.
- Manual/external suspension is recorded as `panel`/manual.
- Admin unlock: `coin:server:unlock <id> --force --reason="..."` (no auto-resume).

## Auto-delete stuck

- `coin:enforce --dry-run`
- Check `scheduled_delete_at`, `delete_pending_since`, `delete_attempts`.
- Wings failure leaves the server in place; fix connectivity; retry hourly.
- Never use `withForce`.

## Backup or snapshot failed

- Check binary/`mariadb-dump`, DB grants, disk, `storage/app/coin-system/backups` and
  `storage/app/coin-system/snapshots` permissions, and free space.
- `coin:update` aborts before the official update and notifies admins; fix and retry.
- `coin:snapshot` is self-verifying: a non-zero exit means no usable snapshot was produced.
- Restore drill documented in `RESTORE-DRILL.md`.

## Plugin crashed / errored

1. Read `storage/logs/laravel.log`.
2. Disable plugin; replace files with last release.
3. `php artisan p:plugin:install coin-system` (data preserved).
4. `coin:preflight`, `coin:selftest`, `coin:reconcile`.
5. If Safe Mode was used, turn it off consciously.

## Global kill switch / maintenance

- `coin:maintenance on --reason="..."` (billing/topups/transfers paused; cursor gap).
- Settings `billing.enabled=false` stops everything but keeps data.
- Re-enable only after checking health.

## Purge (irreversible)

- `coin:snapshot --label=before-purge --verify`
- `coin:purge --force --confirm-db=panel`
- Only after explicit approval; production requires a verified restore and a fresh external copy of the snapshot.




## Payment auto-unlock

- `php artisan coin:suspension:reconcile` re-suspends drift and auto-unlocks payment-suspended servers with sufficient balance.
- Auto-unlock requires `suspend_source=coin_payment`, an unfrozen wallet, active billing and the configured balance runway.
- It never starts the server.
