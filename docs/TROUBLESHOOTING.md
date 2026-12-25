# Troubleshooting

## Billing is not running

1. `php artisan schedule:list | grep coin` — are the commands registered?
2. Cron: `* * * * * php /opt/pelican-panel/artisan schedule:run` as `www-data`.
3. `php artisan coin:preflight --profile=development`.
4. **Admin → Coin-System → Health & Audit**: last run, queue, failed jobs, gaps.
5. Is `billing.enabled` true and `billing.paused`/`billing.maintenance` false?

## No charges / many `no_usage_data` gaps

- `php artisan schedule:list | grep coin` must show `coin:sample:enqueue` and `coin:bill`.
- The queue worker must be running: `systemctl status pelican-queue`.
- Run `php artisan coin:sample --json`; it should report `status=ok` and a sampled server count.
- Check that `coin_usage_samples` receives rows every 10 seconds.
- A missing, invalid, stale, or node-unreachable sample is never replaced by a guessed usage value. The minute is recorded as `no_usage_data` and is not billed retroactively.
- Do not edit ledger rows to compensate; recover the measurement path first.

## `node_unreachable` gaps

- Wings/node is unreachable or returns no server list.
- The affected minute is recorded as `no_usage_data`; no charge is invented and the cursor advances so a later run cannot guess the old usage.
- Check the node connection with the panel node health or `php artisan p:node:...`.
- Billing resumes automatically when valid samples return.

## `unknown` gaps instead of costs

This is intentional: an unknown runtime state is never guessed as "running" or "stopped", and no usage is invented. Billing resumes after recovery.

## Server widget shows no CPU/RAM/SSD

- The widget only shows a current measurement when the latest sample is fresh (about 60 seconds).
- Check `coin_usage_samples` and the queue worker.
- The widget deliberately shows no invented cost when no Wings data is available.

## Coin buttons do nothing / Livewire returns 500

- Check `storage/logs/laravel-*.log` for `fopen(...storage/framework/cache/data/...)`.
- The cache directory tree must be owned by `www-data:www-data`.
- Run panel Artisan commands as `www-data`, never as root.
- Repair with:
  `chown -R www-data:www-data storage bootstrap/cache`,
  `find storage/framework storage/logs bootstrap/cache -type d -exec chmod 775 {} \;`,
  `find storage/framework storage/logs bootstrap/cache -type f -exec chmod 664 {} \;`,
  then `php artisan cache:clear`, `php artisan view:clear`, `php artisan queue:restart` as `www-data`.
- A plugin page must start with `<x-filament-panels::page>`. A `<style>` or include before that root also makes
  `wire:click` buttons inert.

## Paysafecard PIN issues

- Empty or obviously invalid PINs are rejected before a request is created.
- A duplicate-PIN error means the HMAC hash already exists, even if the old request was processed. The same PIN cannot be reused.
- The PIN is encrypted at rest and is deleted after approval, rejection or cancellation.
- Admins reveal it only through **Top-up Requests → Show PIN**. The action is audited without the PIN and never uses a URL parameter.

## Discord notifications fail

- Check the bot token, guild ID and channel ID in the Discord Notifications admin page.
- Required channel permissions: View Channel, Send Messages, Embed Links.
- A 401 means invalid token; 403 means missing channel/send permissions; 404 means wrong/visible channel; 429 means rate limit.
- The top-up itself is always created even if Discord is down. Retry failures are visible on the request.
- Status updates edit the original message with PATCH, never by creating a new message. If the original message was deleted, Discord returns 404 and the request records a clear update error.
- Use **Retry Discord** in the top-up list for a failed status update.
- The bot token and Paysafecard PIN must never appear in logs or Discord messages.

## Transaction history groups server usage

- This is expected: server charges are displayed once per server and UTC day.
- The amount is recomputed from the underlying paid charge rows, so it updates as the day progresses.
- The admin transaction page has a raw ledger toggle for minute-level audit.
- If a group differs from the ledger, run `coin:reconcile` and compare the group sum with linked `coin_billing_charges.total_micros`.

## Usage Cost Calculator shows partial data

- The calculator uses actual stored samples. A new installation has no history for the previous hour/day.
- Partial coverage is displayed explicitly and only measured intervals are priced.
- No average or cost is invented for missing samples.

## Payment suspension / unlock

- User: top up the wallet, then **Coin Overview → Unlock manually**. No auto-resume.
- Admin: `coin:server:unlock <id> --force --reason="..."`.
- After an unlock, the server remains stopped; the user starts it manually.

## Auto-delete is not triggering

- `billing.auto_delete_minutes` > 0?
- Status must be `payment_suspended` and `scheduled_delete_at` reached.
- `coin:enforce` runs hourly; admin health shows errors.
- Wings unreachable → `delete_pending`, retry, admin alert; no force delete.

## Transfer/top-up blocked

- Disabled globally (`billing.enabled`/`transfers.enabled`)?
- Wallet frozen or transfers blocked?
- Rate limit (5 failed attempts/10 min)?
- Top-up: minimum/maximum amount and Paysafecard PIN provided?

## Plugin `crashed` / `errored`

- The panel shows the plugin status; check the logs (`storage/logs/laravel.log`).
- No DB queries in provider boot; after a failed update, disable the plugin, replace the files, re-enable it.
- Safe Mode (`PANEL_PLUGIN_SAFE_MODE`) skips **all** plugins; reset it deliberately afterwards.
- Heartbeat/health alerts after > 5 min of silence.

## Backup fails

- Is `mariadb-dump`/`mysqldump` present?
- DB user privileges (SELECT, LOCK TABLES, SHOW VIEW, TRIGGER)?
- Free space ≥ 100 MB / 3× coin tables?
- Is the backup directory `storage/app/coin-system/backups` writable (0700, www-data)?
- Is the snapshot directory `storage/app/coin-system/snapshots` writable (0700, www-data) with enough free disk?
- The error is logged as `failed` in `coin_update_backups`; the update is aborted.
- `coin:snapshot` is self-verifying and exits non-zero when any check fails.

## Reconciliation mismatch

- Do not correct automatically. Check the cause (manual SQL changes, failed transaction).
- Corrections only as a documented reversal entry with a reason.
- `coin:reconcile` shows the affected users/wallets.

## Maintenance mode

`coin:maintenance on --reason="..."` / `off`. During this time, no billing/top-up/transfers; the cursor advances with a maintenance gap, no retroactive charge.

## Queue/notifications

- `QUEUE_CONNECTION=database` requires a running worker.
- Filament DB notifications are queued; if the worker is down, they appear delayed.
- Check failed jobs: `php artisan queue:failed`.
