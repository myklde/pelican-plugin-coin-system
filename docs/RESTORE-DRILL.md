# Coin-System — Restore Drill

## 2026-12-12 lifecycle audit (full snapshot)

**Source snapshot:** `storage/app/coin-system/snapshots/20261212T024643Z_v1.5.0_restore-live-source`
(and quiesced `20261212T024742Z_v1.5.0_restore-quiesced`)
**Target:** disposable `coin_restore_audit` / `coin_restore_quiesced` databases and one controlled live restore.

Commands:

```bash
php artisan coin:snapshot --label=restore-quiesced --verify
mysql -e "DROP DATABASE IF EXISTS coin_restore_quiesced; CREATE DATABASE coin_restore_quiesced CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
gunzip -c "$SNAP/coin-tables.sql.gz" | mysql coin_restore_quiesced
```

Observed with cron and the queue worker stopped (quiesced snapshot):

| Metric | Panel | Restore |
|--------|-------|---------|
| Table count mismatches | — | 0 |
| Ledger entries | 532 | 532 |
| Ledger sum (µC) | 10,069,570,577 | 10,069,570,577 |
| Wallets | 3 | 3 |
| Regular balance sum (µC) | 6,064,070,577 | 6,064,070,577 |
| Bonus balance sum (µC) | 0 | 0 |
| Billing charges | 502 | 502 |
| Charge sum (µC) | 8,772,561 | 8,772,561 |

A controlled **live** restore of only `coin_*` tables was also performed with the plugin disabled and the queue
stopped:

1. Verified snapshot.
2. Took a fresh `coin:backup`.
3. Inserted a marker setting `SHOULD_DISAPPEAR`.
4. Restored `coin-tables.sql.gz` into `panel`.
5. Verified the marker was gone and wallet/ledger sums matched the snapshot.
6. Re-enabled the plugin, restarted the queue, ran preflight/selftest/reconcile.

One extra billing charge appeared in the non-quiesced run because billing wrote after the transaction-consistent
dump; ledger and wallet sums still matched. The quiesced run showed exact parity.

## 2026-12-11 Phase 7 drill

**Date:** 2026-12-11
**Backup:** `coin-20261211-000643.sql.gz` (10,951 bytes, SHA-256 recorded in `coin_update_backups`)
**Target:** disposable MariaDB database `coin_system_restore`

## Procedure

```bash
cd /opt/pelican-panel
BACKUP=$(mysql -N panel -e "SELECT filename FROM coin_update_backups WHERE status='ok' ORDER BY id DESC LIMIT 1;")
mysql -e "DROP DATABASE IF EXISTS coin_system_restore; CREATE DATABASE coin_system_restore CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
gunzip -c "storage/app/coin-system/backups/$BACKUP" | mysql coin_system_restore
```

## Result

| Metric | Panel | Restore |
|--------|-------|---------|
| Ledger entries | 26 | 26 |
| Ledger sum (µC) | 507,394,720 | 507,394,720 |
| Wallets | 2 | 2 |
| Wallet balance sum (µC) | 505,894,720 | 505,894,720 |

Reconciliation query on the restore database returned **no mismatches**:

```sql
SELECT w.user_id, w.regular_micros,
       COALESCE(SUM(CASE WHEN e.account='regular' THEN e.amount_micros END),0) AS ledger_regular,
       w.bonus_micros,
       COALESCE(SUM(CASE WHEN e.account='bonus' THEN e.amount_micros END),0) AS ledger_bonus
FROM coin_wallets w
LEFT JOIN coin_ledger_entries e ON e.wallet_id = w.id
GROUP BY w.id
HAVING w.regular_micros <> ledger_regular OR w.bonus_micros <> ledger_bonus;
```

## Fail-Closed Update Backup Test

With the backup directory made non-writable, a sync `UpdatePlugin` job was rejected before `handle`:

```text
gzopen(...): Failed to open stream: Permission denied
UPDATE_ABORTED: Could not open backup streams.
coin_update_backups: failed record created (status=failed)
plugin update did not run
```

Permissions were restored to `0700` afterwards.

## Purge Guard

`coin:purge` without `--force`/`--confirm-db` refused:

```text
Refusing to purge without --force.
exit=1
```

The destructive path requires `--force` **and** a successful backup less than 24 hours old.

## Limitations

- Production restore drill must be repeated on the production target with the production DB user; it cannot be completed from the dev host.
- The backup contains only `coin_*` tables, not core Pelican tables.
