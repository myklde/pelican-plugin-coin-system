<?php

namespace CoinSystem\Jobs;

use Carbon\CarbonImmutable;
use CoinSystem\Services\Billing\UsageSampleService;
use CoinSystem\Services\Settings\SettingsRepository;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Schema;

class CollectUsageSample implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 30;

    public function __construct(public readonly string $slotAt) {}

    public function handle(UsageSampleService $service, SettingsRepository $settings): void
    {
        if (! \CoinSystem\Support\PluginLifecycle::shouldRun()) {
            return;
        }

        if (! $settings->bool('billing.enabled', false)) {
            return;
        }

        if (! Schema::hasTable('coin_usage_samples')) {
            return;
        }

        $service->collect(CarbonImmutable::parse($this->slotAt, 'UTC'));
    }
}
