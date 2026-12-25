<?php

namespace CoinSystem\Console\Commands;

use CoinSystem\Services\Audit\AuditLogger;
use CoinSystem\Services\Billing\SuspensionManager;
use CoinSystem\Services\Ledger\WalletService;
use CoinSystem\Support\UserLookup;
use Illuminate\Console\Command;

class WalletFreezeCommand extends Command
{
    protected $signature = 'coin:wallet:freeze {user : id, username or email} {--unfreeze : Remove the freeze} {--reason= : Mandatory reason}';

    protected $description = 'Freeze or unfreeze a wallet.';

    public function handle(WalletService $wallets, AuditLogger $audit, SuspensionManager $suspension): int
    {
        $reason = trim((string) $this->option('reason'));
        if ($reason === '') {
            $this->error('A mandatory --reason is required.');

            return self::FAILURE;
        }

        $user = UserLookup::find((string) $this->argument('user'));
        if (! $user) {
            $this->error('User not found.');

            return self::FAILURE;
        }

        $wallet = $wallets->findOrCreate((int) $user->id);
        $before = ['frozen_at' => $wallet->frozen_at?->toIso8601String()];
        $unfreeze = (bool) $this->option('unfreeze');

        $wallet->forceFill([
            'frozen_at' => $unfreeze ? null : now('UTC'),
            'frozen_by' => $unfreeze ? null : auth()->id(),
            'freeze_reason' => $unfreeze ? null : $reason,
        ])->save();

        if ($unfreeze) {
            $suspension->unfreezeWallet($wallet);
        } else {
            $suspension->freezeWallet($wallet, auth()->id(), $reason);
        }

        $audit->log(
            $unfreeze ? 'wallet.unfreeze' : 'wallet.freeze',
            'coin_wallet',
            (int) $wallet->id,
            $before,
            ['frozen_at' => $wallet->frozen_at?->toIso8601String()],
            $reason,
            auth()->id(),
            'admin'
        );

        $this->info(($unfreeze ? 'Unfroze' : 'Froze') . ' wallet for ' . $user->username . '.');

        return self::SUCCESS;
    }
}
