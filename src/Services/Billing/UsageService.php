<?php

namespace CoinSystem\Services\Billing;

use App\Models\Server;
use CoinSystem\Models\UsageSample;
use Carbon\CarbonInterface;

class UsageService
{
    public function __construct(
        private readonly UsageAggregator $aggregator,
        private readonly PricingService $pricing,
    ) {}

    /**
     * Latest usable point-in-time measurement for a server.
     *
     * @return array<string, mixed>|null
     */
    public function latest(Server $server, ?CarbonInterface $at = null, ?string $billingStatus = null): ?array
    {
        $sample = UsageSample::query()
            ->where('server_id', (int) $server->id)
            ->orderByDesc('measured_at')
            ->orderByDesc('id')
            ->first();

        if (! $sample || $sample->measured_at === null) {
            return null;
        }

        if (in_array($sample->status, ['stale', 'node_unreachable', 'node_maintenance', 'node_missing', 'unknown_state'], true)) {
            return null;
        }

        $at ??= now('UTC');
        $age = max(0, $at->getTimestamp() - $sample->measured_at->getTimestamp());
        $maxAge = max(30, (int) config('coin-system.billing.sample_interval_seconds', 10) * 6);

        if ($age > $maxAge) {
            return [
                'available' => false,
                'stale' => true,
                'sample' => $sample,
                'age_seconds' => $age,
            ];
        }

        // The widget shows the cost of one full minute at the latest measured
        // rate. This is an estimate; the actual charge uses every sample.
        $displaySeconds = 60;
        $full = $sample->state === 'running';

        $aggregate = [
            'has_data' => false,
            'sample_count' => 1,
            'cpu_seconds' => 0,
            'memory_seconds' => 0,
            'disk_seconds' => 0,
            'covered_seconds' => $displaySeconds,
            'cpu_milli_percent_seconds' => 0,
            'memory_byte_seconds' => 0,
            'disk_byte_seconds' => 0,
            'cpu_milli_percent_avg' => 0,
            'memory_bytes_avg' => 0,
            'disk_bytes_avg' => 0,
            'running_seconds' => 0,
            'stopped_seconds' => 0,
            'dominant_state' => $sample->state,
        ];

        if ($full && $sample->cpu_milli_percent !== null) {
            $aggregate['has_data'] = true;
            $aggregate['cpu_seconds'] = $displaySeconds;
            $aggregate['cpu_milli_percent_seconds'] = (int) $sample->cpu_milli_percent * $displaySeconds;
            $aggregate['cpu_milli_percent_avg'] = (int) $sample->cpu_milli_percent;
        }

        if ($full && $sample->memory_bytes !== null) {
            $aggregate['has_data'] = true;
            $aggregate['memory_seconds'] = $displaySeconds;
            $aggregate['memory_byte_seconds'] = (int) $sample->memory_bytes * $displaySeconds;
            $aggregate['memory_bytes_avg'] = (int) $sample->memory_bytes;
        }

        if ($sample->disk_bytes !== null) {
            $aggregate['has_data'] = true;
            $aggregate['disk_seconds'] = $displaySeconds;
            $aggregate['disk_byte_seconds'] = (int) $sample->disk_bytes * $displaySeconds;
            $aggregate['disk_bytes_avg'] = (int) $sample->disk_bytes;
        }

        $noCost = in_array($billingStatus, ['manually_suspended', 'frozen'], true);
        $diskOnly = $billingStatus === 'payment_suspended'
            || in_array($server->status, [
                \App\Enums\ServerState::Installing,
                \App\Enums\ServerState::InstallFailed,
                \App\Enums\ServerState::ReinstallFailed,
                \App\Enums\ServerState::RestoringBackup,
            ], true);

        $billingAggregate = $aggregate;

        if ($noCost) {
            $billingAggregate = $this->emptyAggregate($billingAggregate);
        } elseif ($diskOnly) {
            $billingAggregate['cpu_seconds'] = 0;
            $billingAggregate['cpu_milli_percent_seconds'] = 0;
            $billingAggregate['cpu_milli_percent_avg'] = 0;
            $billingAggregate['memory_seconds'] = 0;
            $billingAggregate['memory_byte_seconds'] = 0;
            $billingAggregate['memory_bytes_avg'] = 0;
            $billingAggregate['covered_seconds'] = $billingAggregate['disk_seconds'];
        }

        $tariff = $this->pricing->tariffFor((int) $server->id);
        $price = $tariff ? $this->pricing->priceFor($tariff, $at) : null;
        $quote = $this->pricing->quoteForAggregate($billingAggregate, $tariff, $price);

        return [
            'available' => (bool) $aggregate['has_data'],
            'stale' => false,
            'sample' => $sample,
            'age_seconds' => $age,
            'usage' => $aggregate,
            'quote' => $quote,
            'billable' => ! $noCost,
            'hourly' => $this->pricing->hourlyFromQuote($quote),
            'daily' => $this->pricing->dailyFromQuote($quote),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function minute(Server $server, CarbonInterface $minute, string $billingStatus = 'active', bool $diskOnly = false): array
    {
        $aggregate = $this->aggregator->forMinute($server, $minute, $billingStatus, $diskOnly);
        $tariff = $this->pricing->tariffFor((int) $server->id);
        $price = $tariff ? $this->pricing->priceFor($tariff, $minute) : null;

        return [
            'aggregate' => $aggregate,
            'quote' => $this->pricing->quoteForAggregate($aggregate, $tariff, $price),
        ];
    }

    /**
     * @param  array<string, mixed>  $aggregate
     * @return array<string, mixed>
     */
    private function emptyAggregate(array $aggregate): array
    {
        foreach (['cpu_seconds', 'memory_seconds', 'disk_seconds', 'covered_seconds', 'cpu_milli_percent_seconds', 'memory_byte_seconds', 'disk_byte_seconds', 'cpu_milli_percent_avg', 'memory_bytes_avg', 'disk_bytes_avg'] as $key) {
            $aggregate[$key] = 0;
        }

        return $aggregate;
    }
}
