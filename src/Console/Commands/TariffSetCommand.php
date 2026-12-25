<?php

namespace CoinSystem\Console\Commands;

use CoinSystem\Models\Tariff;
use CoinSystem\Models\TariffPrice;
use CoinSystem\Services\Audit\AuditLogger;
use CoinSystem\Support\CoinPrice;
use Illuminate\Console\Command;
use InvalidArgumentException;

class TariffSetCommand extends Command
{
    protected $signature = 'coin:tariff:set {tariff=default : default, id or name} {--memory= : price per MiB-minute} {--cpu= : price per 100% core-minute} {--disk= : price per MiB-minute} {--coins : interpret the price options as Coins with up to 10 decimals (default: micro-coins)}';

    protected $description = 'Set independent RAM/CPU/SSD prices for a tariff and create a price version.';

    public function handle(AuditLogger $audit): int
    {
        $identifier = (string) $this->argument('tariff');
        $tariff = $identifier === 'default'
            ? Tariff::default()
            : (is_numeric($identifier) ? Tariff::query()->find((int) $identifier) : Tariff::query()->where('name', $identifier)->first());

        if (! $tariff) {
            $this->error('Tariff not found.');

            return self::FAILURE;
        }

        $before = [
            'memory' => (int) $tariff->memory_price_micros,
            'cpu' => (int) $tariff->cpu_price_micros,
            'disk' => (int) $tariff->disk_price_micros,
            'memory_pico' => (int) ($tariff->memory_price_pico ?: CoinPrice::fromMicros((int) $tariff->memory_price_micros)),
            'cpu_pico' => (int) ($tariff->cpu_price_pico ?: CoinPrice::fromMicros((int) $tariff->cpu_price_micros)),
            'disk_pico' => (int) ($tariff->disk_price_pico ?: CoinPrice::fromMicros((int) $tariff->disk_price_micros)),
        ];

        $updates = [];
        $useCoins = (bool) $this->option('coins');

        foreach (['memory', 'cpu', 'disk'] as $component) {
            $value = $this->option($component);

            if ($value === null) {
                continue;
            }

            if ($useCoins) {
                try {
                    $pico = CoinPrice::parse((string) $value);
                } catch (InvalidArgumentException $exception) {
                    $this->error(ucfirst($component) . ' price is invalid: ' . $exception->getMessage());

                    return self::FAILURE;
                }

                if ($pico < 0) {
                    $this->error(ucfirst($component) . ' price cannot be negative.');

                    return self::FAILURE;
                }
            } else {
                $micros = max(0, (int) $value);
                $pico = CoinPrice::fromMicros($micros);
            }

            $updates[$component . '_price_micros'] = CoinPrice::toMicros($pico);
            $updates[$component . '_price_pico'] = $pico;
        }

        if ($updates === []) {
            $this->error('Provide at least one of --memory, --cpu, --disk.');

            return self::FAILURE;
        }

        $tariff->forceFill($updates)->save();

        TariffPrice::query()->updateOrCreate(
            ['tariff_id' => $tariff->id, 'effective_from' => now('UTC')->startOfMinute()],
            [
                'memory_price_micros' => $tariff->memory_price_micros,
                'cpu_price_micros' => $tariff->cpu_price_micros,
                'disk_price_micros' => $tariff->disk_price_micros,
                'memory_price_pico' => $tariff->memory_price_pico,
                'cpu_price_pico' => $tariff->cpu_price_pico,
                'disk_price_pico' => $tariff->disk_price_pico,
                'note' => 'CLI price update',
                'created_by' => auth()->id(),
                'created_at' => now('UTC'),
            ]
        );

        $audit->log('pricing.update', 'coin_tariff', (int) $tariff->id, $before, [
            'memory' => (int) $tariff->memory_price_micros,
            'cpu' => (int) $tariff->cpu_price_micros,
            'disk' => (int) $tariff->disk_price_micros,
            'memory_pico' => (int) $tariff->memory_price_pico,
            'cpu_pico' => (int) $tariff->cpu_price_pico,
            'disk_pico' => (int) $tariff->disk_price_pico,
        ], 'Price update', auth()->id(), 'admin');

        $this->info('Updated tariff ' . $tariff->name . '.');

        return self::SUCCESS;
    }
}
