<?php

namespace CoinSystem\Services\Billing;

use App\Enums\ServerState;
use App\Models\Server;
use Carbon\CarbonInterface;

class UsagePeriodService
{
    public function __construct(
        private readonly UsageAggregator $aggregator,
        private readonly PricingService $pricing,
    ) {}

    /**
     * Time-weighted actual usage and cost for an arbitrary period.
     *
     * The display aggregate always contains the measured actual usage. The
     * billing aggregate applies the current billing state (manual suspension,
     * payment suspension, installing) before pricing. Nothing is extrapolated.
     *
     * @return array<string, mixed>
     */
    public function summarize(
        Server $server,
        CarbonInterface $from,
        CarbonInterface $to,
        ?string $billingStatus = null,
    ): array {
        $billingStatus ??= 'active';
        $diskOnly = $billingStatus === 'payment_suspended'
            || in_array($server->status, [
                ServerState::Installing,
                ServerState::InstallFailed,
                ServerState::ReinstallFailed,
                ServerState::RestoringBackup,
            ], true);

        $aggregate = $this->aggregator->forRange($server, $from, $to, $billingStatus, $diskOnly);
        $noCost = in_array($billingStatus, ['manually_suspended', 'frozen'], true);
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
            $billingAggregate['coverage_percent'] = $aggregate['target_seconds'] > 0
                ? (int) max(0, min(100, round(($billingAggregate['covered_seconds'] / $aggregate['target_seconds']) * 100)))
                : 0;
        }

        $tariff = $this->pricing->tariffFor((int) $server->id);
        $price = $tariff ? $this->pricing->priceFor($tariff, $to) : null;
        $quote = $this->pricing->quoteForAggregate($billingAggregate, $tariff, $price);

        return [
            'aggregate' => $aggregate,
            'billing_aggregate' => $billingAggregate,
            'quote' => $quote,
            'has_data' => (bool) $aggregate['has_data'],
            'coverage_percent' => (int) $aggregate['coverage_percent'],
            'covered_seconds' => (int) $aggregate['covered_seconds'],
            'target_seconds' => (int) $aggregate['target_seconds'],
            'complete' => (int) $aggregate['coverage_percent'] >= 95,
            'billable' => ! $noCost,
        ];
    }

    /**
     * @param  array<string, mixed>  $aggregate
     * @return array<string, mixed>
     */
    private function emptyAggregate(array $aggregate): array
    {
        foreach (['cpu_seconds', 'memory_seconds', 'disk_seconds', 'covered_seconds', 'cpu_milli_percent_seconds', 'memory_byte_seconds', 'disk_byte_seconds', 'cpu_milli_percent_avg', 'memory_bytes_avg', 'disk_bytes_avg', 'coverage_percent'] as $key) {
            $aggregate[$key] = 0;
        }

        return $aggregate;
    }
}
