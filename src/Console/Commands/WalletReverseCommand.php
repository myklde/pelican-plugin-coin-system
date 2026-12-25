<?php

namespace CoinSystem\Console\Commands;

use CoinSystem\Models\LedgerTransaction;
use CoinSystem\Services\Audit\AuditLogger;
use CoinSystem\Services\Ledger\InsufficientFundsException;
use CoinSystem\Services\Ledger\LedgerService;
use CoinSystem\Support\Micros;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class WalletReverseCommand extends Command
{
    protected $signature = 'coin:wallet:reverse {tx : Ledger transaction id} {--reason= : Mandatory reason}';

    protected $description = 'Create a compensating entry for an admin adjustment.';

    public function handle(LedgerService $ledger, AuditLogger $audit): int
    {
        $reason = trim((string) $this->option('reason'));
        if ($reason === '') {
            $this->error('A mandatory --reason is required.');

            return self::FAILURE;
        }

        $tx = LedgerTransaction::query()->find((int) $this->argument('tx'));
        if (! $tx) {
            $this->error('Ledger transaction not found.');

            return self::FAILURE;
        }

        if ($tx->type !== 'admin_adjust') {
            $this->error('Only admin_adjust transactions can be reversed by this command.');

            return self::FAILURE;
        }

        if (! $tx->user_id) {
            $this->error('Transaction has no user.');

            return self::FAILURE;
        }

        $amount = abs((int) $tx->amount_micros);
        $key = 'admin_reverse:' . $tx->id;

        try {
            $reversal = (int) $tx->amount_micros > 0
                ? $ledger->debit((int) $tx->user_id, $amount, 'admin_adjust', $key, [
                    'actor_id' => auth()->id(),
                    'actor_kind' => 'admin',
                    'meta' => ['reversed_tx_id' => (int) $tx->id, 'reason' => $reason],
                ])
                : $ledger->credit((int) $tx->user_id, $amount, 'admin_adjust', $key, [
                    'actor_id' => auth()->id(),
                    'actor_kind' => 'admin',
                    'meta' => ['reversed_tx_id' => (int) $tx->id, 'reason' => $reason],
                ]);
        } catch (InsufficientFundsException $exception) {
            $this->error('Cannot reverse: available balance is ' . Micros::format($exception->availableMicros) . '.');

            return self::FAILURE;
        }

        $audit->log(
            'wallet.reverse',
            'coin_ledger_tx',
            (int) $reversal->id,
            ['reversed_tx_id' => (int) $tx->id],
            ['amount' => $amount],
            $reason,
            auth()->id(),
            'admin'
        );

        $this->info('Created reversing transaction ' . $reversal->id . ' for original ' . $tx->id . '.');

        return self::SUCCESS;
    }
}
