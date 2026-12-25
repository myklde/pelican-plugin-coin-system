# Uninstall

## Without data loss (default)

**Admin → Plugins → Coin System → Uninstall** or:

```bash
cd /opt/pelican-panel
php artisan p:plugin:uninstall coin-system
```

The plugin removes its migration records but **no coin data**:

- Every migration has a no-op `down()`.
- `coin_*` tables and the ledger are preserved.
- A reinstall finds the data and continues to use it.

## Delete files

The UI/CLI can optionally remove the plugin files. Data remains in the DB. For a later reinstall, import the release ZIP again.

## Permanent data deletion

Only after a fresh, verified snapshot:

```bash
sudo -u www-data php artisan coin:snapshot --label=before-purge --verify
sudo -u www-data php artisan coin:purge --force --confirm-db=panel
```

`coin:purge` also refuses to run if no successful database backup less than 24 h old exists. It deletes all
`coin_*` tables and the append-only triggers. This step is irreversible.

## Before uninstalling

- Create and verify a full snapshot: `php artisan coin:snapshot --label=pre-uninstall --verify`.
- Optionally check `coin:reconcile`.
- Uninstall through the official plugin manager; every `down()` is a no-op and no coin data is removed.
- Reinstall replays the additive migrations and the idempotent seeder; existing wallets, ledger, top-ups and settings are reused.
- No core tables are changed; a rollback is possible via the snapshot/release ZIP and, only if data was damaged, a documented DB restore.
