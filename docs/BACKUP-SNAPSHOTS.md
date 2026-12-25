# Versioned Backups and Rollback

Every larger Coin-System change must start with a restorable snapshot. This is a permanent project rule and is also recorded in `AGENTS.md`.

## Snapshot layout

`coin:snapshot` is the canonical full snapshot command. It writes to
`storage/app/coin-system/snapshots` (configurable) and produces:

```
storage/app/coin-system/snapshots/20261212T024151Z_v1.5.0_lifecycle-audit/
  plugin/                          # complete plugin source directory
  coin-system-src-v1.5.0.zip       # source archive
  coin-tables.sql.gz               # transaction-consistent coin_* dump
  manifest.json                    # version, build/Git info, tables, migrations
  README.txt                       # snapshot metadata and restore steps
  CHECKSUMS.sha256                 # SHA-256 for every file
```

The name contains UTC time, the plugin version and the label. A snapshot never
overwrites an existing directory; a collision appends a short random suffix.
The snapshot directory is `0700`; the dump, source archive, manifest, README and
`CHECKSUMS.sha256` are `0600`. Sensitive environment files (for example `.env`),
credentials, tokens and private keys are never copied into snapshots.

## Create a snapshot

```bash
cd /opt/pelican-panel
sudo -u www-data php artisan coin:snapshot --label=pre-change --verify
```

`--label` is a short reason (stored in the name and manifest). `--verify` runs the
full verification immediately and fails the command if any check fails.

Manual external snapshots remain valid for archiving, for example under
`/opt/backup/coin-system/`. Keep them outside the plugin and outside `dist/`:

```bash
set -e
umask 077
STAMP=$(date -u +%Y%m%dT%H%M%SZ)
VERSION=$(cd /opt/pelican-panel/plugins/coin-system && php -r '$m=json_decode(file_get_contents("plugin.json"),true); echo $m["version"];')
DIR="/opt/backup/coin-system/${STAMP}_v${VERSION}_pre-CHANGE"
mkdir -p "$DIR"
cp -R /opt/pelican-panel/plugins/coin-system/. "$DIR/plugin/"
tar czf "$DIR/coin-system-src-v${VERSION}.tgz" -C /opt/pelican-panel/plugins coin-system
mysqldump --single-transaction --quick --no-tablespaces panel \
  coin_wallets coin_ledger_tx coin_ledger_entries coin_billing_state \
  coin_billing_charges coin_billing_runs coin_billing_gaps coin_billing_periods \
  coin_usage_samples coin_tariffs coin_tariff_prices coin_server_tariffs \
  coin_topup_requests coin_claims coin_bonus_grants coin_bonus_usages \
  coin_settings coin_plugin_state coin_audit_log \
  | gzip -9 > "$DIR/coin-tables.sql.gz"
```

`umask 077` creates the external snapshot directory and files with private permissions
(`0700` directories, `0600` files). Prefer `php artisan coin:snapshot` for normal
snapshots; it applies Laravel private Storage visibility automatically.

Create a README in an external snapshot with the version, date, reason and restore steps.

## Verify before editing

```bash
# Snapshot by name or absolute path
sudo -u www-data php artisan coin:snapshot:verify <snapshot-name-or-path>
```

The command checks the directory, plugin source, manifest JSON, version match,
source archive and checksum, gzip dump and `CREATE TABLE coin_` content, the
no-environment-file check and every line of `CHECKSUMS.sha256`.

For an external manual snapshot:

```bash
test -d "$DIR/plugin/src"
gzip -t "$DIR/coin-tables.sql.gz"
tar tzf "$DIR/coin-system-src-v${VERSION}.tgz" | head
sha256sum "$DIR"/*
```

Never start a larger change if these checks fail. Create a new snapshot for each change; do not overwrite previous snapshots.

## Rollback: source code only

1. Take a fresh database backup first if billing has run since the snapshot.
2. Disable or uninstall the plugin through the official Pelican plugin management.
3. Replace `plugins/coin-system` with the snapshot `plugin/` directory.
4. `chown -R www-data:www-data plugins/coin-system`.
5. Run `php artisan p:plugin:install coin-system` (migrations are additive and idempotent).
6. Run `php artisan coin:preflight --profile=development`, `coin:selftest`, and `coin:reconcile`.
7. Restart the queue worker (`php artisan queue:restart`).

## Rollback: data

Data rollback is a last resort. The ledger is append-only and newer billing/top-up entries must not be silently destroyed.

1. Stop billing (`coin:maintenance on --reason="restore"` or pause billing) and stop the queue worker.
2. Take a fresh full snapshot of the current state (`coin:snapshot --label=pre-restore --verify`).
3. Restore only the affected `coin_*` tables from the snapshot dump, never core Pelican tables:

   ```bash
   SNAP=storage/app/coin-system/snapshots/<snapshot-name>
   gunzip -c "$SNAP/coin-tables.sql.gz" | mysql panel
   ```

4. Run `coin:reconcile`, `coin:selftest` and `coin:preflight`.
5. Restart the queue worker and resume billing, then monitor the first cycles.

A quiesced snapshot (cron and queue stopped while it is created) is required when exact row-count parity
is needed after restore. Snapshot manifest counts are captured after the transaction-consistent dump;
concurrent billing can legitimately add rows after the dump. The dump checksum and ledger/wallet sums are
the authoritative restore evidence.

A restore into a disposable database is the safe rehearsal:

```bash
mysql -e "CREATE DATABASE coin_restore CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
gunzip -c "$SNAP/coin-tables.sql.gz" | mysql coin_restore
```

## What not to do

- Do not overwrite an existing snapshot.
- Do not run a destructive migration rollback just to return to an old plugin version.
- Do not restore an old wallet/ledger dump over newer transactions without an explicit, documented decision.
- Do not keep mutable backups inside `plugins/coin-system`; updates replace that directory.
