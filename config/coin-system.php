<?php

return [
    // Immutable defaults. Mutable operational settings live in the coin_settings DB table.
    'version' => '2.2.4',
    'currency' => [
        'name' => 'Coins',
        'symbol' => '🪙',
        'decimals' => 2,
    ],
    'topup' => [
        // Payment currency shown for top-up amounts. Independent of the coin symbol above.
        'currency_symbol' => '€',
    ],
    'money' => [
        'micros_per_coin' => 1_000_000,
    ],
    'billing' => [
        'catch_up_minutes' => 1440,
        'charge_retention_days' => 90,
        'gap_retention_days' => 180,
        'health_retention_days' => 30,
        // Actual usage is sampled inside every billing minute. A sample is only
        // accepted when it was taken close to its scheduled slot.
        'sample_interval_seconds' => 10,
        'sample_stale_seconds' => 30,
        'sample_retention_days' => 7,
    ],
    'backup' => [
        'keep_files' => 5,
        'keep_days' => 30,
        'max_bytes' => 200 * 1024 * 1024,
        'path' => 'coin-system/backups',
    ],
    'preflight' => [
        // Empty by default: no network connection is attempted for PF-16.
        'production_probe_host' => env('COIN_PREFLIGHT_PRODUCTION_PROBE_HOST', ''),
        'production_probe_port' => (int) env('COIN_PREFLIGHT_PRODUCTION_PROBE_PORT', 443),
        'production_probe_timeout' => (int) env('COIN_PREFLIGHT_PRODUCTION_PROBE_TIMEOUT', 2),
    ],
];
