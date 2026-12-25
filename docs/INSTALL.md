# Installation

## Requirements

- Pelican `^1.0.0-rc.4` (verified 1.0.0), plugin API v1
- PHP 8.4/8.5 64-bit, Laravel 13, Filament 5, MariaDB 11.8+
- `pdo_mysql`, `intl`, `mbstring`, `zip`, `zlib`, `bcmath`
- Cron `* * * * * php artisan schedule:run`
- Queue worker (`queue:work`) active
- `mariadb-dump`/`mysqldump` for backups

## Before installing

```bash
cd /opt/pelican-panel   # or /var/www/pelican
php artisan about
php artisan p:plugin:list
php artisan coin:preflight --profile=development   # after install
```

Backup of the panel DB (recommended):

```bash
mysqldump --single-transaction panel | gzip > /opt/backup/panel-before-coin.sql.gz
```

## Installation via the UI

1. Open **Admin → Plugins → Import**.
2. Select `coin-system-2.2.5.zip`.
3. After the upload, click **Install**.
4. Watch the queue worker; installation runs in the background.
5. The plugin must appear as `enabled`.

## Manual installation

```bash
unzip coin-system-2.2.5.zip -d /opt/pelican-panel/plugins/coin-system
chown -R www-data:www-data /opt/pelican-panel/plugins/coin-system
cd /opt/pelican-panel
php artisan p:plugin:install coin-system
```

## After installation

```bash
php artisan coin:preflight --profile=development
php artisan coin:selftest
php artisan coin:reconcile
php artisan view:clear
php artisan queue:restart
php artisan schedule:list | grep coin
```

Expected:
- Preflight: 0 FAIL. The production profile reports PF-16 as NOT CONFIGURED until `coin-system.preflight.production_probe_host` is set; an empty value performs no network connection.
- Selftest: `Coin-System self-test passed`.
- Reconcile: `Ledger reconciliation clean`.
- Scheduler: `coin:sample:enqueue`, `coin:bill`, `coin:bonus:expire`, `coin:warn`, `coin:enforce`, `coin:suspension:reconcile`, `coin:prune`, `coin:rollup`.

## First steps in the panel

1. **Admin → Coin-System → Settings**: currency, signup credit, thresholds, top-up.
2. **Prices & Tariffs**: set actual-usage RAM/SSD prices and the CPU price per 100% core-minute; optionally assign tariffs per server.
3. **Wallets**: existing users automatically have wallets.
4. **Health**: check billing/queue status.
5. As a user: open the **Coins** sidebar; test a top-up/transfer.

## Uninstall

See [UNINSTALL.md](UNINSTALL.md). Data is preserved.
