<?php

namespace CoinSystem\Console\Commands;

use App\Enums\PluginStatus;
use App\Models\Plugin;
use CoinSystem\Services\Backup\SnapshotService;
use CoinSystem\Services\Notifications\NotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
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
            $error = mb_substr($exception->getMessage(), 0, 220);
            Log::warning('Coin-System full pre-update snapshot failed; update will continue.', ['error' => $error]);

            try {
                $notifications->toAdmins(
                    'update_backup_failed',
                    'Coin backup failed',
                    'Full pre-update snapshot failed: ' . $error . ' The update will continue. Run coin:backup manually to create a database backup.',
                    'update_backup_failed:update:' . now('UTC')->timestamp
                );
            } catch (\Throwable) {
            }

            $this->warn('Full snapshot failed; continuing update without a database backup: ' . $error);

            try {
                $snapshot = $snapshots->createCodeOnly('pre-update-code');
                $this->info('Code-only rollback snapshot created: ' . $snapshot['path']);
            } catch (\Throwable $codeException) {
                report($codeException);
                $snapshot = null;
                $this->warn('Code-only rollback snapshot could not be created; continuing update without automatic rollback.');
            }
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
                if ($snapshot !== null) {
                    $this->rollback($snapshot['path'], $notifications, $snapshots);
                    $this->error('Update failed; previous plugin code was restored from the snapshot.');
                } else {
                    $this->error('Update failed and no rollback snapshot was available.');
                }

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

            if ($snapshot !== null) {
                $this->rollback($snapshot['path'], $notifications, $snapshots);
            } else {
                $this->error('No rollback snapshot was available.');
            }

            return self::FAILURE;
        }
    }

    private function rollback(string $snapshotPath, NotificationService $notifications, SnapshotService $snapshots): void
    {
        $target = plugin_path('coin-system');

        try {
            $snapshots->restorePluginSource($snapshotPath, $target);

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
