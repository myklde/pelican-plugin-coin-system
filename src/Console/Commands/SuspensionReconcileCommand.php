<?php

namespace CoinSystem\Console\Commands;

use CoinSystem\Services\Billing\SuspensionManager;
use CoinSystem\Services\Settings\SettingsRepository;
use Illuminate\Console\Command;

class SuspensionReconcileCommand extends Command
{
    protected $signature = 'coin:suspension:reconcile';

    protected $description = 'Reconcile Coin-System suspension state with the Pelican core.';

    public function handle(SuspensionManager $suspension, SettingsRepository $settings): int
    {
        if (! $settings->bool('billing.enabled', false)) {
            $this->line('Billing is disabled; suspension reconciliation skipped.');

            return self::SUCCESS;
        }

        $result = $suspension->reconcile();
        $this->line(sprintf(
            'checked=%d unlocked=%d resuspended=%d manual_detected=%d errors=%d',
            $result['checked'],
            $result['unlocked'] ?? 0,
            $result['resuspended'],
            $result['manual_detected'],
            $result['errors']
        ));

        return $result['errors'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
