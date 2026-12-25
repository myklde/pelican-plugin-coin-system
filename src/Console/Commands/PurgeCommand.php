<?php

namespace CoinSystem\Console\Commands;

use CoinSystem\Services\Backup\DatabaseBackupService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PurgeCommand extends Command
{
    protected $signature = 'coin:purge {--force : Required confirmation} {--confirm-db= : Exact database name, required for safety}';

    protected $description = 'Permanently drop all coin tables after a fresh backup.';

    public function handle(DatabaseBackupService $backup): int
    {
        if (! $this->option('force')) {
            $this->error('Refusing to purge without --force.');

            return self::FAILURE;
        }

        $currentDatabase = DB::connection()->getDatabaseName();

        if ((string) $this->option('confirm-db') !== (string) $currentDatabase) {
            $this->error('Refusing to purge: confirm with --confirm-db=' . $currentDatabase . ' (current: ' . $currentDatabase . ').');

            return self::FAILURE;
        }

        $latest = $backup->latestSuccessful();
        if (! $latest || ! $latest->created_at || $latest->created_at->lt(now('UTC')->subDay())) {
            $this->error('A successful backup less than 24 hours old is required. Run coin:backup first.');

            return self::FAILURE;
        }

        $tables = $backup->coinTables();

        if ($tables === []) {
            $this->info('No coin tables found.');

            return self::SUCCESS;
        }

        $this->warn('Dropping ' . count($tables) . ' coin tables. This cannot be undone.');
        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        try {
            foreach (['coin_ledger_tx', 'coin_ledger_entries', 'coin_audit_log'] as $table) {
                foreach (['update', 'delete'] as $operation) {
                    DB::statement('DROP TRIGGER IF EXISTS `trg_' . $table . '_no_' . $operation . '`');
                }
            }

            foreach (array_reverse($tables) as $table) {
                Schema::dropIfExists($table);
            }

            // Reinstall must be able to recreate the schema after a purge.
            if (Schema::hasTable('migrations')) {
                DB::table('migrations')->where('migration', 'like', '%coin%')->delete();
            }
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }

        $this->info('Purged all coin tables and plugin migration records.');

        return self::SUCCESS;
    }
}
