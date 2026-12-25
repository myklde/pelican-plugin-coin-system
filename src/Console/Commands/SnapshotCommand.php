<?php

namespace CoinSystem\Console\Commands;

use CoinSystem\Services\Backup\SnapshotService;
use Illuminate\Console\Command;

class SnapshotCommand extends Command
{
    protected $signature = 'coin:snapshot {--label=manual : Snapshot label} {--verify : Verify checksums immediately}';

    protected $description = 'Create a full versioned Coin-System snapshot (source, database, config, checksums).';

    public function handle(SnapshotService $snapshots): int
    {
        try {
            $result = $snapshots->create((string) $this->option('label'));
            $this->info('Snapshot created: ' . $result['path']);

            if ($this->option('verify')) {
                return $this->verify($snapshots, $result['path']);
            }

            return self::SUCCESS;
        } catch (\Throwable $exception) {
            report($exception);
            $this->error('Snapshot failed: ' . $exception->getMessage());

            return self::FAILURE;
        }
    }

    private function verify(SnapshotService $snapshots, string $path): int
    {
        $result = $snapshots->verify($path);
        $this->table(['Check', 'Result', 'Detail'], array_map(
            fn (array $check): array => [$check['name'], $check['ok'] ? 'PASS' : 'FAIL', $check['detail']],
            $result['checks']
        ));

        return $result['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
