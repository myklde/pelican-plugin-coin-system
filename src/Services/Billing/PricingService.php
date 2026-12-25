<?php

namespace CoinSystem\Services\Billing;

use App\Models\Server;
use CoinSystem\Models\ServerTariff;
use CoinSystem\Models\Tariff;
use CoinSystem\Models\TariffPrice;
use CoinSystem\Support\CoinPrice;
use Carbon\CarbonInterface;

class PricingService
{
    private const CPU_UNITS_PER_FULL_CORE = 100_000; // milli-percent
    private const BYTES_PER_MIB = 1_048_576;
    private const SECONDS_PER_MINUTE = 60;
    private const MONEY_SCALE = 24; // decimal places of micro-coins used during calculations

    /**
     * Legacy preview based on allocated units. Callers that show live server
     * cost must use the actual-usage path instead.
     *
     * @return array<string, mixed>
     */
    public function quote(Server $server, CarbonInterface $minute): array
    {
        $tariff = $this->tariffFor((int) $server->id);
        $price = $tariff ? $this->priceFor($tariff, $minute) : null;

        return $this->quoteForUnits(
            (int) $server->memory,
            (int) $server->cpu,
            (int) $server->disk,
            $tariff,
            $price
        );
    }

    /**
     * Preview cost for one minute of the supplied usage.
     *
     * CPU is priced per 100% (one full core-equivalent), so 100% costs one
     * rate, 200% costs two rates and 400% costs four rates. RAM and SSD are
     * priced per actual MiB.
     *
     * @return array<string, mixed>
     */
    public function quoteForUnits(int $memoryMib, int $cpuPercent, int $diskMib, ?Tariff $tariff = null, ?TariffPrice $price = null): array
    {
        return $this->quoteForMilliPercent($memoryMib, max(0, $cpuPercent) * 1000, $diskMib, $tariff, $price);
    }

    /**
     * @return array<string, mixed>
     */
    public function quoteForMilliPercent(int $memoryMib, int $cpuMilliPercent, int $diskMib, ?Tariff $tariff = null, ?TariffPrice $price = null): array
    {
        $aggregate = [
            'has_data' => true,
            'sample_count' => 1,
            'cpu_seconds' => self::SECONDS_PER_MINUTE,
            'memory_seconds' => self::SECONDS_PER_MINUTE,
            'disk_seconds' => self::SECONDS_PER_MINUTE,
            'covered_seconds' => self::SECONDS_PER_MINUTE,
            'cpu_milli_percent_seconds' => max(0, $cpuMilliPercent) * self::SECONDS_PER_MINUTE,
            'memory_byte_seconds' => max(0, $memoryMib) * self::BYTES_PER_MIB * self::SECONDS_PER_MINUTE,
            'disk_byte_seconds' => max(0, $diskMib) * self::BYTES_PER_MIB * self::SECONDS_PER_MINUTE,
            'cpu_milli_percent_avg' => max(0, $cpuMilliPercent),
            'memory_bytes_avg' => max(0, $memoryMib) * self::BYTES_PER_MIB,
            'disk_bytes_avg' => max(0, $diskMib) * self::BYTES_PER_MIB,
        ];

        return $this->quoteForAggregate($aggregate, $tariff, $price);
    }

    /**
     * Price an aggregated actual-usage minute and return exact component costs.
     *
     * @param  array<string, mixed>  $aggregate
     * @return array<string, mixed>
     */
    public function quoteForAggregate(array $aggregate, ?Tariff $tariff = null, ?TariffPrice $price = null): array
    {
        $tariff ??= Tariff::default();
        $price ??= $tariff ? $this->priceFor($tariff, now('UTC')) : null;

        $memoryPico = $this->ratePico($price, $tariff, 'memory');
        $cpuPico = $this->ratePico($price, $tariff, 'cpu');
        $diskPico = $this->ratePico($price, $tariff, 'disk');

        $cpuExact = $this->exactCost(
            (int) ($aggregate['cpu_milli_percent_seconds'] ?? 0),
            $cpuPico,
            self::CPU_UNITS_PER_FULL_CORE
        );
        $memoryExact = $this->exactCost(
            (int) ($aggregate['memory_byte_seconds'] ?? 0),
            $memoryPico,
            self::BYTES_PER_MIB
        );
        $diskExact = $this->exactCost(
            (int) ($aggregate['disk_byte_seconds'] ?? 0),
            $diskPico,
            self::BYTES_PER_MIB
        );

        $exact = [
            'memory' => $memoryExact,
            'cpu' => $cpuExact,
            'disk' => $diskExact,
        ];
        $exactTotal = bcadd(bcadd($memoryExact, $cpuExact, self::MONEY_SCALE), $diskExact, self::MONEY_SCALE);

        $memoryCharge = $this->rounded($memoryExact);
        $cpuCharge = $this->rounded($cpuExact);
        $diskCharge = $this->rounded($diskExact);

        return [
            'tariff_id' => $tariff?->id,
            'price_version_id' => $price?->id,
            // Legacy micro-coin columns remain for compatibility; pico fields
            // are the authoritative price snapshot for new charges.
            'memory_price_micros' => CoinPrice::toMicros($memoryPico),
            'cpu_price_micros' => CoinPrice::toMicros($cpuPico),
            'disk_price_micros' => CoinPrice::toMicros($diskPico),
            'memory_price_pico' => $memoryPico,
            'cpu_price_pico' => $cpuPico,
            'disk_price_pico' => $diskPico,
            'cpu_basis_percent' => 100,
            'memory_mib' => $this->bytesToMib((int) ($aggregate['memory_bytes_avg'] ?? 0)),
            'cpu_percent' => intdiv((int) ($aggregate['cpu_milli_percent_avg'] ?? 0) + 50, 100),
            'disk_mib' => $this->bytesToMib((int) ($aggregate['disk_bytes_avg'] ?? 0)),
            'cpu_milli_percent' => (int) ($aggregate['cpu_milli_percent_avg'] ?? 0),
            'memory_bytes' => (int) ($aggregate['memory_bytes_avg'] ?? 0),
            'disk_bytes' => (int) ($aggregate['disk_bytes_avg'] ?? 0),
            'cpu_seconds' => (int) ($aggregate['cpu_seconds'] ?? 0),
            'memory_seconds' => (int) ($aggregate['memory_seconds'] ?? 0),
            'disk_seconds' => (int) ($aggregate['disk_seconds'] ?? 0),
            'covered_seconds' => (int) ($aggregate['covered_seconds'] ?? 0),
            'sample_count' => (int) ($aggregate['sample_count'] ?? 0),
            'has_data' => (bool) ($aggregate['has_data'] ?? false),
            'memory_charge_micros' => $memoryCharge,
            'cpu_charge_micros' => $cpuCharge,
            'disk_charge_micros' => $diskCharge,
            'total_micros' => $memoryCharge + $cpuCharge + $diskCharge,
            'exact_micros' => $exact,
            'exact_total_micros' => $exactTotal,
        ];
    }

    /**
     * Apply a carried fractional residue and split the rounded total across
     * components using largest remainders. The component values always add up
     * exactly to the charged total, and sub-micro-coin fractions are not lost.
     *
     * @param  array{memory: string, cpu: string, disk: string}  $exact
     * @return array{memory: int, cpu: int, disk: int, total: int, residual: string}
     */
    public function allocate(array $exact, string $carriedResidual = '0'): array
    {
        $entries = [];

        foreach (['memory', 'cpu', 'disk'] as $component) {
            $value = $exact[$component] ?? '0';
            $floor = (int) bcdiv($value, '1', 0);
            $fraction = bcsub($value, (string) $floor, self::MONEY_SCALE);
            $entries[$component] = ['floor' => $floor, 'fraction' => $fraction];
        }

        $carried = bcadd(bcadd($exact['memory'] ?? '0', $exact['cpu'] ?? '0', self::MONEY_SCALE), $exact['disk'] ?? '0', self::MONEY_SCALE);
        $withResidual = bcadd($carried, $carriedResidual, self::MONEY_SCALE);
        $total = (int) bcdiv($withResidual, '1', 0);
        $residual = bcsub($withResidual, (string) $total, self::MONEY_SCALE);

        $allocated = array_map(fn (array $entry): int => $entry['floor'], $entries);
        $remainder = $total - array_sum($allocated);

        if ($remainder > 0) {
            uasort($entries, fn (array $a, array $b): int => bccomp($b['fraction'], $a['fraction'], 12));

            foreach (array_keys($entries) as $component) {
                if ($remainder <= 0) {
                    break;
                }

                $allocated[$component]++;
                $remainder--;
            }
        }

        return [
            'memory' => max(0, $allocated['memory']),
            'cpu' => max(0, $allocated['cpu']),
            'disk' => max(0, $allocated['disk']),
            'total' => max(0, $total),
            'residual' => $residual,
        ];
    }

    public function hourlyFromQuote(array $quote): int
    {
        return $this->minutesFromQuote($quote, 60);
    }

    public function dailyFromQuote(array $quote): int
    {
        return $this->minutesFromQuote($quote, 1440);
    }

    public function tariffFor(int $serverId): ?Tariff
    {
        $override = ServerTariff::query()->where('server_id', $serverId)->first();

        if ($override && $override->tariff) {
            return $override->tariff;
        }

        return Tariff::default();
    }

    public function priceFor(Tariff $tariff, CarbonInterface $minute): ?TariffPrice
    {
        $price = TariffPrice::query()
            ->where('tariff_id', $tariff->id)
            ->where('effective_from', '<=', $minute)
            ->orderByDesc('effective_from')
            ->first();

        if ($price) {
            return $price;
        }

        // Configuration may predate the first price version; use current values.
        $memoryPico = $this->modelRatePico($tariff, 'memory');
        $cpuPico = $this->modelRatePico($tariff, 'cpu');
        $diskPico = $this->modelRatePico($tariff, 'disk');

        return new TariffPrice([
            'tariff_id' => $tariff->id,
            'effective_from' => $minute,
            'memory_price_micros' => CoinPrice::toMicros($memoryPico),
            'cpu_price_micros' => CoinPrice::toMicros($cpuPico),
            'disk_price_micros' => CoinPrice::toMicros($diskPico),
            'memory_price_pico' => $memoryPico,
            'cpu_price_pico' => $cpuPico,
            'disk_price_pico' => $diskPico,
        ]);
    }

    private function ratePico(?TariffPrice $price, ?Tariff $tariff, string $component): int
    {
        $source = $price ?? $tariff;

        return $source ? $this->modelRatePico($source, $component) : 0;
    }

    private function modelRatePico(Tariff|TariffPrice $model, string $component): int
    {
        $pico = $model->getAttribute($component . '_price_pico');

        if ($pico !== null && (int) $pico > 0) {
            return (int) $pico;
        }

        return CoinPrice::fromMicros((int) $model->getAttribute($component . '_price_micros'));
    }

    private function exactCost(int $weightedUnits, int $ratePico, int $unitsPerUnit): string
    {
        if ($weightedUnits <= 0 || $ratePico <= 0) {
            return '0.' . str_repeat('0', self::MONEY_SCALE);
        }

        $denominator = (string) ($unitsPerUnit * self::SECONDS_PER_MINUTE * CoinPrice::PICO_PER_MICRO);

        return bcdiv(bcmul((string) $weightedUnits, (string) $ratePico, 0), $denominator, self::MONEY_SCALE);
    }

    private function minutesFromQuote(array $quote, int $minutes): int
    {
        $exact = (string) ($quote['exact_total_micros'] ?? $quote['total_micros'] ?? 0);

        return max(0, (int) bcadd(bcmul($exact, (string) $minutes, self::MONEY_SCALE), '0.5', 0));
    }

    private function rounded(string $value): int
    {
        return max(0, (int) bcadd($value, '0.5', 0));
    }

    private function bytesToMib(int $bytes): int
    {
        if ($bytes <= 0) {
            return 0;
        }

        return intdiv($bytes + intdiv(self::BYTES_PER_MIB, 2), self::BYTES_PER_MIB);
    }
}
