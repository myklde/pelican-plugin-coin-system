<?php

namespace CoinSystem\Console\Commands;

use App\Models\Server;
use CoinSystem\Models\BillingState;
use CoinSystem\Services\Billing\SuspensionManager;
use CoinSystem\Services\Settings\SettingsRepository;
use Illuminate\Console\Command;

class ServerUnlockCommand extends Command
{
    protected $signature = 'coin:server:unlock {server : Server id} {--reason= : Mandatory reason} {--force : Admin override regardless of balance}';

    protected $description = 'Manually unlock a payment-suspended server (never automatic).';

    public function handle(SuspensionManager $suspension, SettingsRepository $settings): int
    {
        $reason = trim((string) $this->option('reason'));
        if ($reason === '') {
            $this->error('A mandatory --reason is required.');

            return self::FAILURE;
        }

        $server = Server::query()->find((int) $this->argument('server'));
        if (! $server) {
            $this->error('Server not found.');

            return self::FAILURE;
        }

        $state = BillingState::query()->where('server_id', $server->id)->first();
        if (! $state) {
            $this->error('No billing state for this server.');

            return self::FAILURE;
        }

        if (! $this->option('force')) {
            $minimum = max(0, $settings->int('billing.unlock_min_micros', 0));
            $balance = app(\CoinSystem\Services\Ledger\LedgerService::class)->balances((int) $server->owner_id)['available'];

            if ($minimum > 0 && $balance < $minimum) {
                $this->error('Balance below unlock minimum. Use --force for an admin override.');

                return self::FAILURE;
            }
        }

        if (! $suspension->unlock($server, $state, auth()->id(), $reason)) {
            $this->error('Unlock failed; see logs.');

            return self::FAILURE;
        }

        $this->info('Server ' . $server->id . ' unlocked. It remains stopped until started manually.');

        return self::SUCCESS;
    }
}
