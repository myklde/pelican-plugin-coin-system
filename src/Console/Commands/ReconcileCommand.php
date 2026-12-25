<?php

namespace CoinSystem\Console\Commands;

use CoinSystem\Services\Ledger\LedgerService;
use Illuminate\Console\Command;

class ReconcileCommand extends Command
{
    protected $signature = 'coin:reconcile {--user= : Limit to one user id}';

    protected $description = 'Compare materialized wallet balances with the append-only ledger.';

    public function handle(LedgerService $ledger): int
    {
        $result = $ledger->reconcile($this->option('user') !== null ? (int) $this->option('user') : null);

        if ($result['ok']) {
            $this->info('Ledger reconciliation clean.');

            return self::SUCCESS;
        }

        $this->error('Ledger reconciliation found ' . count($result['mismatches']) . ' mismatch(es).');
        $this->table(
            ['user_id', 'wallet regular', 'ledger regular', 'wallet bonus', 'ledger bonus'],
            array_map(fn (array $row): array => [
                $row['user_id'],
                $row['regular'],
                $row['regular_ledger'],
                $row['bonus'],
                $row['bonus_ledger'],
            ], $result['mismatches'])
        );

        return self::FAILURE;
    }
}
