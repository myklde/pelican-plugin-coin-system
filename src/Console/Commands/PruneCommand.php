<?php

namespace CoinSystem\Console\Commands;

use CoinSystem\Models\BillingCharge;
use CoinSystem\Models\BillingGap;
use CoinSystem\Models\HealthCheck;
use CoinSystem\Models\UsageSample;
use CoinSystem\Services\Settings\SettingsRepository;
use Illuminate\Console\Command;

class PruneCommand extends Command
{
    protected $signature = 'coin:prune';

    protected $description = 'Prune old raw billing charges, health rows and resolved gaps.';

    public function handle(SettingsRepository $settings): int
    {
        $chargeDays = max(1, $settings->int('billing.charge_retention_days', 90));
        $healthDays = max(1, $settings->int('billing.health_retention_days', 30));
        $gapDays = max(1, $settings->int('billing.gap_retention_days', 180));
        $sampleDays = max(1, $settings->int('billing.sample_retention_days', (int) config('coin-system.billing.sample_retention_days', 7)));

        $charges = BillingCharge::query()->where('minute_at', '<', now('UTC')->subDays($chargeDays))->delete();
        $health = HealthCheck::query()->where('created_at', '<', now('UTC')->subDays($healthDays))->delete();
        $gaps = BillingGap::query()->whereNotNull('resolved_at')->where('created_at', '<', now('UTC')->subDays($gapDays))->delete();
        $samples = UsageSample::query()->where('measured_at', '<', now('UTC')->subDays($sampleDays))->delete();

        $this->info("Pruned charges={$charges} health={$health} gaps={$gaps} samples={$samples}.");

        return self::SUCCESS;
    }
}
