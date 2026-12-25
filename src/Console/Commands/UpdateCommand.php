<?php

namespace CoinSystem\Console\Commands;

use App\Enums\PluginStatus;
use App\Models\Plugin;
use CoinSystem\Services\Backup\SnapshotService;
use CoinSystem\Services\Notifications\NotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

class UpdateCommand extends Command
{
    protected $signature = 'coin:update {--reason=plugin-update : Snapshot reason}';

    protected $description = 'Create a full snapshot, run the official plugin update, and roll back code on failure.';

    public function handle(SnapshotService $snapshots, NotificationService $notifications): int
    {
        Plugin::refreshRows();
        $before = Plugin::find('coin-system');

        if (! $before) {
            $this->error('Coin-System plugin was not found.');

            return self::FAILURE;
        }

        if (! $before->isUpdateAvailable()) {
            $this->info('No update is available for Coin-System.');

            return self::SUCCESS;
        }

        $beforeVersion = (string) $before->version;
        $snapshot = null;

        try {
            $snapshot = $snapshots->create((string) $this->option('reason'));
            $this->info('Full snapshot created: ' . $snapshot['path']);
        } catch (\Throwable $exception) {
            report($exception);
            $notifications->toAdmins(
                'update_backup_failed',
                'Coin update aborted',
                'Full pre-update snapshot failed: ' . $exception->getMessage(),
                'update_backup_failed:' . now('UTC')->timestamp
            );
            $this->error('Snapshot failed; update aborted: ' . $exception->getMessage());

            return self::FAILURE;
        }

        try {
            Artisan::call('p:plugin:update', ['id' => 'coin-system']);
            $output = trim(Artisan::output());
            $this->line($output);

            Plugin::refreshRows();
            $after = Plugin::find('coin-system');
            $failed = str_contains($output, 'Could not update plugin')
                || str_contains($output, 'does not exist')
                || ! $after
                || $after->status === PluginStatus::NotInstalled;

            if ($failed) {
                $this->rollback($snapshot['path'], $notifications);
                $this->error('Update failed; previous plugin code was restored from the snapshot.');

                return self::FAILURE;
            }

            try {
                Artisan::call('optimize:clear');
                Artisan::call('queue:restart');
                $this->line('Caches cleared and queue worker restart requested.');
            } catch (\Throwable) {
                // The update succeeded; an operator can clear caches and restart the worker manually.
            }

            $this->info('Update completed: ' . $beforeVersion . ' -> ' . (string) $after->version);

            return self::SUCCESS;
        } catch (\Throwable $exception) {
            report($exception);
            $this->error('Official update failed: ' . $exception->getMessage());
            $this->rollback($snapshot['path'], $notifications);

            return self::FAILURE;
        }
    }

    private function rollback(string $snapshotPath, NotificationService $notifications): void
    {
        $source = $snapshotPath . '/plugin';
        $target = plugin_path('coin-system');

        try {
            if (! File::isDirectory($source)) {
                throw new \RuntimeException('Snapshot plugin directory is missing.');
            }

            File::deleteDirectory($target);
            File::ensureDirectoryExists(dirname($target), 0755);
            File::copyDirectory($source, $target);

            Artisan::call('p:plugin:install', ['id' => 'coin-system']);
            Artisan::call('optimize:clear');
            Artisan::call('queue:restart');

            Plugin::refreshRows();
            $plugin = Plugin::find('coin-system');
            $ok = $plugin !== null && $plugin->status !== PluginStatus::NotInstalled;

            if (! $ok) {
                throw new \RuntimeException('Restored plugin could not be installed.');
            }

            $notifications->toAdmins(
                'update_rolled_back',
                'Coin update rolled back',
                'The Coin-System update failed. The previous plugin code was restored from ' . basename($snapshotPath) . '.',
                'update_rolled_back:' . now('UTC')->timestamp
            );
            $this->warn('Rollback complete from ' . $snapshotPath);
        } catch (\Throwable $exception) {
            report($exception);
            Log::error('Coin-System update rollback failed.', ['error' => $exception->getMessage()]);
            $notifications->toAdmins(
                'update_rollback_failed',
                'Coin update rollback failed',
                'Manual recovery is required. Snapshot: ' . $snapshotPath . '. Error: ' . $exception->getMessage(),
                'update_rollback_failed:' . now('UTC')->timestamp
            );
            $this->error('Rollback failed: ' . $exception->getMessage());
        }
    }
}
