<?php

namespace CoinSystem\Console\Commands;

use Carbon\CarbonImmutable;
use CoinSystem\Services\Billing\UsageSampleService;
use CoinSystem\Services\Settings\SettingsRepository;
use Illuminate\Console\Command;

class SampleCommand extends Command
{
    protected $signature = 'coin:sample {--slot= : UTC slot timestamp; defaults to now} {--json : JSON output}';

    protected $description = 'Collect one actual CPU, RAM and SSD usage sample from Wings.';

    public function handle(UsageSampleService $service, SettingsRepository $settings): int
    {
        if (! $settings->bool('billing.enabled', false)) {
            if ($this->option('json')) {
                $this->line(json_encode(['status' => 'disabled']));
            } else {
                $this->line('Billing is disabled; usage sample skipped.');
            }

            return self::SUCCESS;
        }

        $slot = $this->option('slot')
            ? CarbonImmutable::parse((string) $this->option('slot'), 'UTC')
            : now('UTC');

        $result = $service->collect($slot);

        if ($this->option('json')) {
            $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            $this->line('Usage sample ' . ($result['status'] ?? 'unknown') . ' for ' . ($result['slot_at'] ?? '-'));
            $this->line(sprintf(
                'servers=%d sampled=%d skipped=%d',
                $result['servers'] ?? 0,
                $result['sampled'] ?? 0,
                $result['skipped'] ?? 0
            ));
        }

        return ($result['status'] ?? '') === 'ok' ? self::SUCCESS : self::FAILURE;
    }
}
