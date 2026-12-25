<?php

namespace CoinSystem\Console\Commands;

use CoinSystem\Services\Backup\DatabaseBackupService;
use Illuminate\Console\Command;

class BackupCommand extends Command
{
    protected $signature = 'coin:backup {--reason=manual : Backup reason} {--version-to= : Target plugin version}';

    protected $description = 'Create a compressed backup of all coin tables.';

    public function handle(DatabaseBackupService $backup): int
    {
        try {
            $record = $backup->backup((string) $this->option('reason'), $this->option('version-to'));
            $this->info('Backup created: ' . $record->filename . ' (' . $record->bytes . ' bytes).');

            return self::SUCCESS;
        } catch (\Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
