<?php

namespace CoinSystem\Console\Commands;

use CoinSystem\Services\Ledger\LedgerService;
use CoinSystem\Support\Micros;
use Illuminate\Console\Command;

class ExpireBonusCommand extends Command
{
    protected $signature = 'coin:bonus:expire';

    protected $description = 'Expire due bonus lots and write append-only ledger entries.';

    public function handle(LedgerService $ledger): int
    {
        $expired = $ledger->expireDueBonus();
        $this->info('Expired ' . Micros::format($expired) . ' bonus coins.');

        return self::SUCCESS;
    }
}
