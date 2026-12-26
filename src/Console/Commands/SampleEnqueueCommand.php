<?php

namespace CoinSystem\Console\Commands;

use Carbon\CarbonImmutable;
use CoinSystem\Jobs\CollectUsageSample;
use CoinSystem\Services\Settings\SettingsRepository;
use Illuminate\Console\Command;

class SampleEnqueueCommand extends Command
{
    protected $signature = 'coin:sample:enqueue {--at= : Fixed UTC timestamp for tests} {--interval= : Sample interval in seconds}';

    protected $description = 'Queue the actual-usage samples for the current billing minute.';

    public function handle(SettingsRepository $settings): int
    {
        if (! $settings->bool('billing.enabled', false)) {
            $this->line('Billing is disabled; no usage samples queued.');

            return self::SUCCESS;
        }

        $now = $this->option('at')
            ? CarbonImmutable::parse((string) $this->option('at'), 'UTC')
            : now('UTC');
        $interval = max(1, (int) ($this->option('interval') ?: config('coin-system.billing.sample_interval_seconds', 10)));
        $minute = $now->copy()->utc()->startOfMinute();
        $queued = 0;

        // Sample inside the minute, not exactly on its boundary, so a normal
        // scheduler tick never races the sample that closes the previous minute.
        // Starting at half an interval gives a full interval across the minute
        // boundary (for the default: 5, 15, 25, 35, 45, 55).
        for ($offset = max(1, intdiv($interval, 2)); $offset < 60; $offset += $interval) {
            $slot = $minute->copy()->addSeconds($offset);

            if ($slot->lt($now->copy()->subSeconds(2))) {
                continue;
            }

            $delay = max(0, $slot->getTimestamp() - $now->getTimestamp());
            CollectUsageSample::dispatch($slot->toIso8601String())->delay($delay);
            $queued++;
        }

        $this->line("Queued {$queued} usage sample job(s) for {$minute->toIso8601String()} (interval {$interval}s).");

        return self::SUCCESS;
    }
}
