<?php

namespace Database\Seeders;

use CoinSystem\Models\Setting;
use CoinSystem\Models\Tariff;
use CoinSystem\Models\TariffPrice;
use CoinSystem\Services\Ledger\WalletService;
use CoinSystem\Services\Settings\SettingsRepository;
use CoinSystem\Support\CoinPrice;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CoinSystemSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('coin_plugin_state')) {
            return;
        }

        $this->seedSettings();
        $this->seedDefaultTariff();

        if (Schema::hasTable('coin_wallets') && Schema::hasTable('users')) {
            try {
                app(WalletService::class)->backfillWallets();
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        $version = (string) config('coin-system.version', '0.1.0');
        $manifest = function_exists('plugin_path') ? plugin_path('coin-system', 'plugin.json') : null;

        if ($manifest && is_file($manifest)) {
            try {
                $version = (string) (json_decode((string) file_get_contents($manifest), true, 512, JSON_THROW_ON_ERROR)['version'] ?? $version);
            } catch (\Throwable) {
                // Keep the config fallback.
            }
        }

        DB::table('coin_plugin_state')->updateOrInsert(
            ['id' => 1],
            [
                'plugin_version' => $version,
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        app(SettingsRepository::class)->forget();
    }

    private function seedSettings(): void
    {
        if (! Schema::hasTable('coin_settings')) {
            return;
        }

        $defaults = [
            'currency.name' => ['Coins', 'string'],
            'currency.symbol' => ['🪙', 'string'],
            'currency.decimals' => [2, 'int'],
            'billing.enabled' => [true, 'bool'],
            'billing.maintenance' => [false, 'bool'],
            'billing.paused' => [false, 'bool'],
            'billing.grace_minutes' => [0, 'int'],
            'billing.auto_delete_minutes' => [0, 'int'],
            'billing.warning_minutes' => [1440, 'int'],
            'billing.pre_suspend_minutes' => [60, 'int'],
            'billing.unlock_min_micros' => [0, 'int'],
            'billing.catch_up_minutes' => [1440, 'int'],
            'billing.auto_unlock_enabled' => [true, 'bool'],
            'billing.auto_unlock_minutes' => [60, 'int'],
            'billing.charge_retention_days' => [90, 'int'],
            'billing.health_retention_days' => [30, 'int'],
            'billing.gap_retention_days' => [180, 'int'],
            'billing.sample_retention_days' => [7, 'int'],
            'topup.currency_symbol' => ['€', 'string'],
            'topup.min_eur_cents' => [500, 'int'],
            'topup.max_eur_cents' => [100000, 'int'],
            'topup.rate_micros_per_eur_cent' => [1000000, 'int'],
            'topup.quote_ttl_hours' => [24, 'int'],
            'topup.methods' => [
                [
                    'paysafecard' => ['label' => 'Paysafecard', 'enabled' => true],
                    'steam' => ['label' => 'Steam Gift Card', 'enabled' => true],
                ],
                'json',
            ],
            'topup.instructions' => ['Enter your Paysafecard PIN or Steam Gift Card code with the request. An administrator will verify it manually before coins are credited.', 'string'],
            'topup.discord_url' => ['', 'string'],
            'discord.enabled' => [false, 'bool'],
            'discord.guild_id' => ['', 'string'],
            'discord.channel_id' => ['', 'string'],
            'discord.bot_token' => ['', 'string'],
            'transfers.enabled' => [true, 'bool'],
            'transfers.min_micros' => [0, 'int'],
            'signup.enabled' => [true, 'bool'],
            'signup.amount_micros' => [0, 'int'],
            'backup.keep_files' => [5, 'int'],
            'backup.keep_days' => [30, 'int'],
            'backup.max_bytes' => [200 * 1024 * 1024, 'int'],
        ];

        foreach ($defaults as $key => [$value, $type]) {
            Setting::query()->firstOrCreate(
                ['key' => $key],
                ['value' => $value, 'type' => $type]
            );
        }

        // Existing installations may predate Paysafecard or Steam Gift Card.
        // Keep historical method keys but ensure both current labels exist.
        $settings = app(SettingsRepository::class);
        $settings->forget();
        $methods = $settings->get('topup.methods', []);

        if (is_array($methods)) {
            $changed = false;

            if (! isset($methods['paysafecard'])) {
                $methods['paysafecard'] = ['label' => 'Paysafecard', 'enabled' => true];
                $changed = true;
            }

            if (! isset($methods['steam'])) {
                $methods['steam'] = ['label' => 'Steam Gift Card', 'enabled' => true];
                $changed = true;
            }

            if ($changed) {
                $settings->set('topup.methods', $methods, 'json');
            }
        }
    }

    private function seedDefaultTariff(): void
    {
        if (! Schema::hasTable('coin_tariffs') || ! Schema::hasTable('coin_tariff_prices')) {
            return;
        }

        $tariff = Tariff::query()->firstOrCreate(
            ['is_default' => true],
            [
                'name' => 'Default',
                'enabled' => true,
                'memory_price_micros' => 5,
                'cpu_price_micros' => 126,
                'disk_price_micros' => 2,
                'memory_price_pico' => 5_000_000,
                'cpu_price_pico' => 126_000_000,
                'disk_price_pico' => 2_000_000,
                'unlimited_memory_mib' => 0,
                'unlimited_cpu_percent' => 0,
                'unlimited_disk_mib' => 0,
            ]
        );

        if (! TariffPrice::query()->where('tariff_id', $tariff->id)->exists()) {
            TariffPrice::query()->create([
                'tariff_id' => $tariff->id,
                'effective_from' => now('UTC')->startOfMinute(),
                'memory_price_micros' => $tariff->memory_price_micros,
                'cpu_price_micros' => $tariff->cpu_price_micros,
                'disk_price_micros' => $tariff->disk_price_micros,
                'memory_price_pico' => (int) ($tariff->memory_price_pico ?: CoinPrice::fromMicros((int) $tariff->memory_price_micros)),
                'cpu_price_pico' => (int) ($tariff->cpu_price_pico ?: CoinPrice::fromMicros((int) $tariff->cpu_price_micros)),
                'disk_price_pico' => (int) ($tariff->disk_price_pico ?: CoinPrice::fromMicros((int) $tariff->disk_price_micros)),
                'created_at' => now('UTC'),
            ]);
        }
    }
}
