# Update & Backup

## Backup before every update

The plugin automatically backs up all `coin_*` tables before plugin updates:

- **CLI:** `CommandStarting` for `p:plugin:update`, `p:plugin:install`, `p:plugin:uninstall` (when `coin-system` is affected).
- **UI:** `JobProcessing` for `App\Jobs\Plugin\UpdatePlugin`/`InstallPlugin`/`UninstallPlugin`.
- **Manual DB backup:** `php artisan coin:backup --reason="before-update"`.
- **Manual full snapshot:** `php artisan coin:snapshot --label=pre-update --verify`.

On backup failure the update is **aborted** (fail closed) and an admin is notified. A disabled plugin instance is not loaded by the panel; in that case, run `coin:snapshot` or `coin:backup` manually beforehand.

## Recommended update procedure

```bash
cd /opt/pelican-panel
sudo -u www-data php artisan coin:snapshot --label=pre-update --verify
sudo -u www-data php artisan coin:update --reason=update
sudo -u www-data php artisan coin:preflight --profile=development
sudo -u www-data php artisan coin:selftest
sudo -u www-data php artisan coin:reconcile
```

`coin:update` is the recommended wrapper:

1. Verifies that an update is actually available.
2. Creates a full `coin:snapshot` (plugin source, source ZIP, coin-table dump, manifest and checksums; sensitive environment files are excluded).
3. Calls the official `p:plugin:update` path.
4. Treats update errors, `not_installed` status and error output as failure even when the official command exits `0`.
5. Restores the previous plugin code from the snapshot on failure, reinstalls it through the official path, clears caches, restarts the queue and notifies admins.
6. Exits non-zero when the update fails.

The UI update button and plain `p:plugin:update` remain official mechanisms; the `JobProcessing`/`CommandStarting`
guards still enforce a database backup before them.

After a successful update, clear the view cache if the release changed Blade views and restart the queue worker so
jobs load the new code:

```bash
sudo -u www-data php artisan view:clear
sudo -u www-data php artisan queue:restart
```

Every release keeps ledger, billing and top-up rows intact; migrations are additive.

## One-click updates (optional)

For the panel's update check, `plugin.json` can include an `update_url`. Format:

```json
{
  "*": {
    "version": "0.1.1",
    "download_url": "https://example.tld/coin-system-0.1.1.zip",
    "sha256": "..."
  }
}
```

Without an `update_url`, the panel shows no automatic update check; updates happen manually via import/`p:plugin:update`.

## Backup contents

- Only `coin_*` tables, not the entire panel DB.
- gzip, SHA-256, size, version, status in `coin_update_backups`.
- Path: `storage/app/coin-system/backups/` (outside the plugin directory).
- Retention: last 5 / 30 days / 200 MB (configurable).
- Restore: see [RESTORE-DRILL.md](RESTORE-DRILL.md).

## Pre-change snapshots

Before a larger change, create a full versioned snapshot:

```bash
sudo -u www-data php artisan coin:snapshot --label=pre-change --verify
sudo -u www-data php artisan coin:snapshot:verify <snapshot-name-or-path>
```

See [BACKUP-SNAPSHOTS.md](BACKUP-SNAPSHOTS.md). Never overwrite an older snapshot. A code rollback replaces the plugin
directory; a data rollback restores only the relevant coin tables after a fresh backup and a documented decision.

## Rollback

### Automatic (failed update)

`coin:update` restores the previous plugin directory from its pre-update snapshot, re-runs the official install path,
clears caches, restarts the queue and notifies admins. Confirm with `p:plugin:list`, `coin:selftest` and
`coin:reconcile`.

### Manual

1. Take a fresh snapshot/backup of the current state.
2. Reset the plugin files to the previous version (import the release ZIP or copy `snapshot/plugin`).
3. Run `php artisan p:plugin:install coin-system` (migrations are additive and idempotent).
4. `php artisan coin:preflight`, `coin:selftest`, `coin:reconcile`.
5. Restore coin tables from the snapshot dump only if data was actually damaged, and only after a documented decision.
6. Do not change any core files.
