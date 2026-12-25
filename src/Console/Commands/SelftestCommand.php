<?php

namespace CoinSystem\Console\Commands;

use App\Models\Server;
use CoinSystem\Models\BillingCharge;
use CoinSystem\Models\BonusGrant;
use CoinSystem\Models\LedgerTransaction;
use CoinSystem\Models\UsageSample;
use CoinSystem\Models\Wallet;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SelftestCommand extends Command
{
    protected $signature = 'coin:selftest';

    protected $description = 'Read-only integrity checks for wallets, ledger, bonus lots and health.';

    public function handle(): int
    {
        $failures = [];

        $negative = Wallet::query()
            ->whereRaw('regular_micros < 0 OR bonus_micros < 0')
            ->count();
        if ($negative > 0) {
            $failures[] = "negative wallets: {$negative}";
        }

        $duplicateKeys = DB::table('coin_ledger_tx')
            ->select('idempotency_key', DB::raw('COUNT(*) as c'))
            ->groupBy('idempotency_key')
            ->having('c', '>', 1)
            ->count();
        if ($duplicateKeys > 0) {
            $failures[] = "duplicate idempotency keys: {$duplicateKeys}";
        }

        $orphanLots = BonusGrant::query()
            ->whereRaw('remaining_micros > amount_micros')
            ->count();
        if ($orphanLots > 0) {
            $failures[] = "invalid bonus lots: {$orphanLots}";
        }

        $badCharges = BillingCharge::query()
            ->whereRaw('memory_charge_micros + cpu_charge_micros + disk_charge_micros <> total_micros')
            ->count();
        if ($badCharges > 0) {
            $failures[] = "billing component sums do not match totals: {$badCharges}";
        }

        $badSeconds = BillingCharge::query()
            ->where('billed_seconds', '>', 60)
            ->count();
        if ($badSeconds > 0) {
            $failures[] = "billing charges with more than 60 covered seconds: {$badSeconds}";
        }

        if (DB::getSchemaBuilder()->hasTable('coin_usage_samples') && Server::query()->exists()) {
            $lastSample = UsageSample::query()->max('measured_at');

            if ($lastSample !== null) {
                $sampleAge = now('UTC')->diffInMinutes(\Carbon\CarbonImmutable::parse((string) $lastSample, 'UTC'));

                if ($sampleAge > 5) {
                    $this->warn("Last usage sample is {$sampleAge} minutes old.");
                }
            } else {
                $this->warn('No usage samples exist yet; actual-usage billing will record gaps until the queue runs.');
            }
        }

        $lastRun = LedgerTransaction::query()->max('created_at');
        if ($lastRun === null) {
            $this->warn('No ledger transactions yet.');
        }

        $state = DB::table('coin_plugin_state')->where('id', 1)->first();
        if ($state && $state->last_billing_run_at) {
            $age = now()->diffInMinutes($state->last_billing_run_at);
            if ($age > 5) {
                $this->warn("Last billing run is {$age} minutes old.");
            }
        }

        if ($failures !== []) {
            foreach ($failures as $failure) {
                $this->error($failure);
            }

            return self::FAILURE;
        }

        $this->info('Coin-System self-test passed.');

        return self::SUCCESS;
    }
}
