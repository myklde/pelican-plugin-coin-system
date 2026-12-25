<?php

namespace CoinSystem\Console\Commands;

use CoinSystem\Models\MaintenanceWindow;
use CoinSystem\Services\Audit\AuditLogger;
use CoinSystem\Services\Settings\SettingsRepository;
use Illuminate\Console\Command;

class MaintenanceCommand extends Command
{
    protected $signature = 'coin:maintenance {state : on|off} {--reason= : Mandatory reason for on} {--hours=24 : Window length for on}';

    protected $description = 'Enable or disable Coin-System maintenance (billing/topups/transfers).';

    public function handle(SettingsRepository $settings, AuditLogger $audit): int
    {
        $state = strtolower((string) $this->argument('state'));
        if (! in_array($state, ['on', 'off'], true)) {
            $this->error('State must be on or off.');

            return self::FAILURE;
        }

        $reason = trim((string) $this->option('reason')) ?: 'Manual maintenance toggle';
        $on = $state === 'on';

        $settings->set('billing.maintenance', $on, 'bool', auth()->id());

        if ($on) {
            MaintenanceWindow::create([
                'scope' => 'global',
                'starts_at' => now('UTC'),
                'ends_at' => now('UTC')->addHours(max(1, (int) $this->option('hours'))),
                'reason' => $reason,
                'created_by' => auth()->id(),
                'created_at' => now('UTC'),
            ]);
        } else {
            MaintenanceWindow::query()->whereNull('cancelled_at')->where('scope', 'global')->update(['cancelled_at' => now('UTC')]);
        }

        $audit->log($on ? 'billing.maintenance_on' : 'billing.maintenance_off', 'global', null, [], ['state' => $state], $reason, auth()->id(), 'admin');

        $this->info('Coin maintenance ' . $state . '.');

        return self::SUCCESS;
    }
}
