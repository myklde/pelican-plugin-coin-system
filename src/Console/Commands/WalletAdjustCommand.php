<?php

namespace CoinSystem\Console\Commands;

use CoinSystem\Services\Audit\AuditLogger;
use CoinSystem\Services\Ledger\InsufficientFundsException;
use CoinSystem\Services\Ledger\LedgerService;
use CoinSystem\Services\Ledger\WalletService;
use CoinSystem\Services\Notifications\NotificationService;
use CoinSystem\Support\Micros;
use CoinSystem\Support\UserLookup;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class WalletAdjustCommand extends Command
{
    protected $signature = 'coin:wallet:adjust {user : id, username or email} {amount : coins, e.g. 12.50} {--debit : Debit instead of credit} {--reason= : Mandatory reason}';

    protected $description = 'Manually credit or debit a wallet with a mandatory reason.';

    public function handle(LedgerService $ledger, WalletService $wallets, AuditLogger $audit, NotificationService $notifications): int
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

        try {
            $amount = abs(Micros::parse((string) $this->argument('amount')));
        } catch (\Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        if ($amount <= 0) {
            $this->error('Amount must be greater than zero.');

            return self::FAILURE;
        }

        $debit = (bool) $this->option('debit');
        $wallet = $wallets->findOrCreate((int) $user->id);
        $before = ['regular' => (int) $wallet->regular_micros, 'bonus' => (int) $wallet->bonus_micros];

        try {
            $tx = $debit
                ? $ledger->debit((int) $user->id, $amount, 'admin_adjust', 'admin_adjust:' . Str::uuid(), [
                    'actor_id' => auth()->id(),
                    'actor_kind' => 'admin',
                    'meta' => ['reason' => $reason],
                ])
                : $ledger->credit((int) $user->id, $amount, 'admin_adjust', 'admin_adjust:' . Str::uuid(), [
                    'actor_id' => auth()->id(),
                    'actor_kind' => 'admin',
                    'meta' => ['reason' => $reason],
                ]);
        } catch (InsufficientFundsException $exception) {
            $this->error('Insufficient funds: available ' . Micros::format($exception->availableMicros) . '.');

            return self::FAILURE;
        }

        $wallet->refresh();
        $audit->log(
            $debit ? 'wallet.debit' : 'wallet.credit',
            'coin_wallet',
            (int) $wallet->id,
            $before,
            ['regular' => (int) $wallet->regular_micros, 'bonus' => (int) $wallet->bonus_micros, 'tx_id' => $tx->id],
            $reason,
            auth()->id(),
            'admin'
        );

        if (! $debit) {
            $notifications->toUser($user->id, 'coin_credit', 'Coins credited', Micros::format($amount) . ' coins were credited to your wallet.', 'admin_credit:' . $tx->id);
        }

        $this->info(($debit ? 'Debited ' : 'Credited ') . Micros::format($amount) . ' coins to ' . $user->username . '.');

        return self::SUCCESS;
    }
}
