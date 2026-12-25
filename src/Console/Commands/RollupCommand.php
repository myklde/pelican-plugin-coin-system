<?php

namespace CoinSystem\Console\Commands;

use CoinSystem\Models\BillingCharge;
use CoinSystem\Models\BillingPeriod;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RollupCommand extends Command
{
    protected $signature = 'coin:rollup {--date= : UTC date (Y-m-d), default yesterday}';

    protected $description = 'Aggregate one day of raw charges into billing periods.';

    public function handle(): int
    {
        $date = $this->option('date') ? \Carbon\CarbonImmutable::parse((string) $this->option('date'), 'UTC') : now('UTC')->subDay();
        $start = $date->startOfDay();
        $end = $date->endOfDay();

        $rows = BillingCharge::query()
            ->whereBetween('minute_at', [$start, $end])
            ->select([
                'server_id',
                'server_uuid',
                'owner_id',
                DB::raw('COUNT(*) as minutes_billed'),
                DB::raw('SUM(memory_charge_micros) as memory_micros'),
                DB::raw('SUM(cpu_charge_micros) as cpu_micros'),
                DB::raw('SUM(disk_charge_micros) as disk_micros'),
                DB::raw('SUM(total_micros) as total_micros'),
            ])
            ->groupBy('server_id', 'server_uuid', 'owner_id')
            ->get();

        $count = 0;

        foreach ($rows as $row) {
            BillingPeriod::query()->updateOrCreate(
                ['server_id' => $row->server_id, 'period_date' => $start->toDateString()],
                [
                    'server_uuid' => $row->server_uuid,
                    'owner_id' => $row->owner_id,
                    'minutes_billed' => (int) $row->minutes_billed,
                    'minutes_suppressed' => 0,
                    'memory_micros' => (int) $row->memory_micros,
                    'cpu_micros' => (int) $row->cpu_micros,
                    'disk_micros' => (int) $row->disk_micros,
                    'total_micros' => (int) $row->total_micros,
                    'closed_at' => now('UTC'),
                ]
            );
            $count++;
        }

        $this->info("Rolled up {$count} period(s) for {$start->toDateString()}.");

        return self::SUCCESS;
    }
}
