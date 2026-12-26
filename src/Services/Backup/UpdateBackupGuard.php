<?php

namespace CoinSystem\Services\Backup;

use CoinSystem\Services\Notifications\NotificationService;
use Illuminate\Support\Facades\Log;

/**
 * Attempts a database backup before plugin lifecycle operations.
 *
 * A backup is a safety measure, not a prerequisite: failures are logged and
 * reported to administrators, but never block an update or uninstall.
 */
class UpdateBackupGuard
{
    public function __construct(
        private readonly DatabaseBackupService $backups,
        private readonly NotificationService $notifications,
    ) {}

    public function attempt(string $reason, string $operation): bool
    {
        try {
            $this->backups->backup($reason);

            return true;
        } catch (\Throwable $exception) {
            $message = mb_substr($exception->getMessage(), 0, 220);

            Log::warning('Coin-System backup failed before ' . $operation . '; continuing.', [
                'reason' => $reason,
                'operation' => $operation,
                'error' => $message,
            ]);

            try {
                $this->notifications->toAdmins(
                    'update_backup_failed',
                    'Coin backup failed',
                    'Automatic backup before ' . $operation . ' failed: ' . $message . ' The operation will continue. Run coin:backup manually to create a backup.',
                    'update_backup_failed:' . $operation . ':' . now('UTC')->timestamp
                );
            } catch (\Throwable) {
                // A notification failure must never block the lifecycle operation.
            }

            return false;
        }
    }
}
