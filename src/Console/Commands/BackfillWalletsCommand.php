<?php

namespace CoinSystem\Console\Commands;

use CoinSystem\Services\Signup\SignupGrantService;
use Illuminate\Console\Command;

class BackfillWalletsCommand extends Command
{
    protected $signature = 'coin:wallets:backfill';

    protected $description = 'Create a wallet for every existing Pelican user.';

    public function handle(SignupGrantService $signup): int
    {
        $created = $signup->backfillWalletsOnly();
        $this->info("Created {$created} wallet(s).");

        return self::SUCCESS;
    }
}
