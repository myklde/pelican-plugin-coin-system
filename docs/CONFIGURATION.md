# Configuration

All operational settings live in the `coin_settings` table and can be changed live via **Admin → Coin-System → Settings**. `config/coin-system.php` contains only immutable defaults.

## Currency

| Setting | Meaning | Default |
|---------|---------|---------|
| `currency.name` | Display name | `Coins` |
| `currency.symbol` | Symbol | `🪙` |
| `currency.decimals` | Display decimal places (0–6) | `2` |

Ledger amounts are stored internally as integer micro-coins (1 coin = 1,000,000 µC). Tariff prices use integer pico-coins (1 coin = 1,000,000,000,000 pico) so the admin pricing interface can accept and display normal Coins with up to 10 decimal places.

## Prices & Tariffs

Prices apply to **actual Wings usage**, never to assigned limits.

- `memory_price_pico`: authoritative price per actual MiB per minute, in pico-coins (entered in Coins, up to 10 decimals)
- `cpu_price_pico`: authoritative price per 100% actual CPU usage per minute, in pico-coins
- `disk_price_pico`: authoritative price per actual MiB per minute, in pico-coins
- `*_price_micros` columns remain as backward-compatible, lower-precision snapshots; billing uses the pico columns.

CPU 100% costs one CPU rate, 200% costs two rates, and 400% costs four rates. A server can use less than its assigned RAM/SSD, and only the used amount is charged.

Each tariff has its own prices. The default tariff applies unless a server override is set. Price changes create a new `coin_tariff_prices` version and take effect from the next minute; historical minutes keep their snapshot.

Assigned `0` values mean unlimited and are display-only for billing. The old `unlimited_*` notional units are retained for compatibility but are not used to invent actual usage.

## Billing

| Setting | Default | Note |
|---------|---------|------|
| `billing.enabled` | `true` | Global kill switch |
| `billing.paused` | `false` | Billing paused; the cursor advances with a gap |
| `billing.maintenance` | `false` | Maintenance mode; top-ups/transfers/billing off |
| `billing.grace_minutes` | `0` (off) | Delays payment suspension, in minutes |
| `billing.auto_delete_minutes` | `0` (off) | Deletion deadline after payment suspension, in minutes; changes recalculate existing payment-suspended deadlines from their suspension time, and a missing deadline is backfilled from the suspension time |
| `billing.warning_minutes` | `1440` | Low-balance warning runway, in minutes |
| `billing.pre_suspend_minutes` | `60` | Pre-suspension warning runway, in minutes |
| `billing.unlock_min_micros` | `0` | Minimum balance for a manual unlock |
| `billing.catch_up_minutes` | `1440` | Catch-up cap; the rest becomes a gap |
| `billing.sample_retention_days` | `7` | Raw usage samples retained for audit/recalculation |
| `billing.sample_interval_seconds` | `10` | Immutable config default; queued sampling interval |
| `billing.sample_stale_seconds` | `30` | A queued sample older than this is ignored; no invented charge |

## Actual Usage Sampling

The scheduler runs `coin:sample:enqueue` every minute. It queues six (by default) `CollectUsageSample` jobs inside the minute. Each job batches one Wings request per node and stores actual `cpu_absolute`, `memory_bytes`, and `disk_bytes` in `coin_usage_samples`.

`coin:bill` then aggregates the samples of the closed minute. Missing, stale, or invalid samples never produce a charge. `coin:prune` removes raw samples after `billing.sample_retention_days`; charge rows and ledger entries are retained separately.

## Top-ups and Payment Methods

Users can choose **Paysafecard** or **Steam Gift Card**. The form collects the payment amount in the configured top-up currency, the calculated coin credit and the code for the selected method.

- Payment codes are encrypted with Laravel Encryption.
- A keyed SHA-256 duplicate hash prevents reuse of the same Paysafecard PIN or Steam Gift Card code, including after processing.
- The encrypted code is deleted from the request after approval, rejection or cancellation; the hash and request history remain.
- Admins can reveal a stored code through an authorized Livewire action. The reveal is audited without the code value.
- The admin list distinguishes the methods by their stored label and only shows a reveal button for a code that is still present.
- Existing historical requests and their stored method labels remain intact.

## Discord Notifications

The optional **Discord Notifications** admin page uses the Discord REST API and does not require a persistent bot process.

| Setting | Meaning |
|---------|---------|
| `discord.enabled` | Send notifications for new top-up requests |
| `discord.bot_token` | Laravel-encrypted bot token; never rendered back in full |
| `discord.guild_id` | Discord server/guild ID |
| `discord.channel_id` | Destination channel ID |

Required channel permissions: **View Channel**, **Send Messages**, **Embed Links**.
Not required: Administrator, Manage Server, Manage Channels, Manage Messages, Read Message History, Message Content Intent or privileged gateway intents.

A new request queues an idempotent notification with status `🟡 Pending`. The request stores the Discord message/channel IDs. Approve, reject, cancel and reverse edit the original message with `PATCH` and add the status, processing admin and processing time. No second message is created. Status failures never block the Pelican action, are recorded on the request and are retried by the queue. A deleted original message is logged and never replaced.

## Top-ups

| Setting | Default |
|---------|---------|
| `topup.currency_symbol` | `€` |
| `topup.min_eur_cents` | `500` (5.00 in the configured payment currency) |
| `topup.max_eur_cents` | `100000` (1000.00 in the configured payment currency) |
| `topup.rate_micros_per_eur_cent` | `1000000` (100 coins per 1 payment currency unit) |
| `topup.quote_ttl_hours` | `24` |
| `topup.methods` | Label map for current and historical requests; Paysafecard and Steam Gift Card are offered |
| `topup.instructions` | Free multi-line text; empty uses the standard manual-verification fallback |
| `topup.discord_url` | optional support link |

Admins edit the payment information in **Settings**. Line breaks are preserved and safe `http(s)`, `www` and e-mail addresses become clickable. Paysafecard and Steam Gift Card are both offered; historical requests keep their stored method key and label.

`topup.currency_symbol` controls how payment amounts and top-up limits are displayed. It is independent of the internal coin symbol (`currency.symbol`, normally `🪙`). The value is free text up to 16 characters; `€`, `$`, `£`, `CHF` and Unicode symbols are accepted. Amounts are always shown as the number followed by a space and the symbol.

Changing the symbol never converts or rewrites historical amounts. Each top-up request stores the payment symbol that was active when it was created. Requests created before this setting existed have no stored symbol and are displayed as `€`, which preserves their original EUR interpretation. Changing the setting affects the form limits, new requests and the configured-currency totals; it does not relabel existing requests.

## Preflight production probe

| Setting | Default | Meaning |
|---------|---------|---------|
| `coin-system.preflight.production_probe_host` | empty | Host used for the production-profile PF-16 reachability check. Empty performs no network connection and reports NOT CONFIGURED. |
| `coin-system.preflight.production_probe_port` | `443` | TCP port for the configured probe host. |
| `coin-system.preflight.production_probe_timeout` | `2` | Connection timeout in seconds. |

These are immutable config values, normally set through `COIN_PREFLIGHT_PRODUCTION_PROBE_HOST`,
`COIN_PREFLIGHT_PRODUCTION_PROBE_PORT` and `COIN_PREFLIGHT_PRODUCTION_PROBE_TIMEOUT`.

## Transfers

- `transfers.enabled` globally.
- `transfers.min_micros` is the minimum amount for each individual user-to-user transfer, stored in micro-coins. `0` disables the minimum check and restores the previous behavior.
- The minimum is checked server-side before any wallet is debited. A rejected transfer creates no transfer row and changes no balance.
- Per wallet: `transfers_blocked_at`.
- No fee, no configurable daily limit; rate limiting applies only to failed attempts.

## Signup credit

- `signup.enabled`, `signup.amount_micros`.
- Only for users created after activation.
- Existing users receive wallets, but no retroactive signup credit.

## Bonus

- Granted via the admin wallet or `coin:bonus:grant`.
- Per lot: amount, remaining amount, expiry date, reason.
- Consumption: bonus before regular, FIFO by expiry.
- Expiry: `coin:bonus:expire` every minute.

## Retention & Backups

| Setting | Default |
|---------|---------|
| `billing.charge_retention_days` | `90` |
| `billing.health_retention_days` | `30` |
| `billing.gap_retention_days` | `180` |
| `backup.keep_files` | `5` |
| `backup.keep_days` | `30` |
| `backup.max_bytes` | `200 MB` |

## Maintenance

`coin:maintenance on --reason="..." --hours=24` sets maintenance mode and a maintenance window. During this time:
- no billing, no top-ups, no transfers;
- the cursor advances with a traceable maintenance gap;
- no retroactive charge after `on`/`off`.




## Payment auto-unlock

- `billing.auto_unlock_enabled` (default `true`)
- `billing.auto_unlock_minutes` (default `60`)
- `billing.unlock_min_micros`

Automatic unlock only applies to Coin-System payment suspensions (`suspend_source=coin_payment`) and never to manual or frozen suspensions.

All billing/safety durations are stored in minutes. The 2.1.2 migration converts the former hour/day keys once and keeps the legacy keys for rollback compatibility; application code reads only the minute keys.
