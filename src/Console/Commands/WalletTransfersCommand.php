<?php

namespace CoinSystem\Console\Commands;

use CoinSystem\Services\Audit\AuditLogger;
use CoinSystem\Services\Ledger\WalletService;
use CoinSystem\Support\UserLookup;
use Illuminate\Console\Command;

class WalletTransfersCommand extends Command
{
    protected $signature = 'coin:wallet:transfers {user : id, username or email} {--enable : Enable transfers} {--disable : Disable transfers} {--reason= : Mandatory reason}';

    protected $description = 'Enable or disable transfers for one wallet.';

    public function handle(WalletService $wallets, AuditLogger $audit): int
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

        $disable = (bool) $this->option('disable');
        if (! $disable && ! $this->option('enable')) {
            $this->error('Choose --enable or --disable.');

            return self::FAILURE;
        }

        $wallet = $wallets->findOrCreate((int) $user->id);
        $before = ['transfers_blocked_at' => $wallet->transfers_blocked_at?->toIso8601String()];

        $wallet->forceFill([
            'transfers_blocked_at' => $disable ? now('UTC') : null,
            'transfers_blocked_by' => $disable ? auth()->id() : null,
            'transfers_reason' => $disable ? $reason : null,
        ])->save();

        $audit->log(
            $disable ? 'wallet.transfers_disabled' : 'wallet.transfers_enabled',
            'coin_wallet',
            (int) $wallet->id,
            $before,
            ['transfers_blocked_at' => $wallet->transfers_blocked_at?->toIso8601String()],
            $reason,
            auth()->id(),
            'admin'
        );

        $this->info(($disable ? 'Disabled' : 'Enabled') . ' transfers for ' . $user->username . '.');

        return self::SUCCESS;
    }
}
