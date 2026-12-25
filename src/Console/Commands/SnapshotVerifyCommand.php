<?php

namespace CoinSystem\Console\Commands;

use CoinSystem\Services\Backup\SnapshotService;
use Illuminate\Console\Command;

class SnapshotVerifyCommand extends Command
{
    protected $signature = 'coin:snapshot:verify {path : Snapshot directory or name under storage/app/coin-system/snapshots}';

    protected $description = 'Verify a Coin-System full snapshot and all checksums.';

    public function handle(SnapshotService $snapshots): int
    {
        try {
            $result = $snapshots->verify((string) $this->argument('path'));
        } catch (\Throwable $exception) {
            report($exception);
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->line('Snapshot: ' . $result['path']);
        $this->table(['Check', 'Result', 'Detail'], array_map(
            fn (array $check): array => [$check['name'], $check['ok'] ? 'PASS' : 'FAIL', $check['detail']],
            $result['checks']
        ));

        return $result['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
