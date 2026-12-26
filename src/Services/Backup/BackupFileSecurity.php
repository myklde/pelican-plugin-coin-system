<?php

namespace CoinSystem\Services\Backup;

use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Explicit, verifiable file permissions for backup and snapshot material.
 *
 * The Laravel local filesystem visibility helpers do not reliably change
 * permissions on every installation, so sensitive files are secured directly
 * and failures are reported instead of being silently ignored.
 */
final class BackupFileSecurity
{
    public static function ensurePrivateDirectory(string $path, string $label = 'directory'): void
    {
        if (! is_dir($path)) {
            if (! @mkdir($path, 0700, true) && ! is_dir($path)) {
                Log::error('Coin-System could not create private ' . $label . '.');
                throw new RuntimeException('Could not create private ' . $label . '.');
            }
        }

        self::restrictDirectory($path, $label);
    }

    public static function restrictDirectory(string $path, string $label = 'directory'): void
    {
        if (! is_dir($path)) {
            throw new RuntimeException('Private ' . $label . ' does not exist.');
        }

        clearstatcache(true, $path);
        $perms = @fileperms($path);

        if ($perms !== false && ($perms & 0777) === 0700) {
            return;
        }

        if (! @chmod($path, 0700)) {
            self::logPermissionFailure('directory', $label);

            throw new RuntimeException('Could not restrict permissions on ' . $label . '.');
        }

        clearstatcache(true, $path);
        $perms = @fileperms($path);

        if ($perms === false || ($perms & 0777) !== 0700) {
            self::logPermissionFailure('directory', $label);

            throw new RuntimeException('Could not verify private permissions on ' . $label . '.');
        }
    }

    public static function restrictFile(string $path, string $label = 'file'): void
    {
        if (! is_file($path)) {
            throw new RuntimeException('Private ' . $label . ' does not exist.');
        }

        clearstatcache(true, $path);
        $perms = @fileperms($path);

        if ($perms !== false && ($perms & 0777) === 0600) {
            return;
        }

        if (! @chmod($path, 0600)) {
            self::logPermissionFailure('file', $label);

            throw new RuntimeException('Could not restrict permissions on ' . $label . '.');
        }

        clearstatcache(true, $path);
        $perms = @fileperms($path);

        if ($perms === false || ($perms & 0777) !== 0600) {
            self::logPermissionFailure('file', $label);

            throw new RuntimeException('Could not verify private permissions on ' . $label . '.');
        }
    }

    public static function writePrivateFile(string $path, string $contents, string $label = 'file'): void
    {
        $directory = dirname($path);
        $temporary = tempnam($directory, '.coin-private-');

        if ($temporary === false) {
            throw new RuntimeException('Could not create temporary ' . $label . '.');
        }

        try {
            self::restrictFile($temporary, 'temporary ' . $label);

            if (file_put_contents($temporary, $contents) === false) {
                throw new RuntimeException('Could not write ' . $label . '.');
            }

            self::restrictFile($temporary, 'temporary ' . $label);

            if (! rename($temporary, $path)) {
                throw new RuntimeException('Could not move ' . $label . ' into place.');
            }

            self::restrictFile($path, $label);
        } catch (\Throwable $exception) {
            self::removeFile($temporary, 'temporary ' . $label);

            throw $exception;
        }
    }

    public static function removeFile(string $path, string $label = 'temporary file'): bool
    {
        if (! file_exists($path)) {
            return true;
        }

        if (! @unlink($path) || file_exists($path)) {
            Log::warning('Coin-System could not remove ' . $label . '.');

            return false;
        }

        return true;
    }

    private static function logPermissionFailure(string $kind, string $label): void
    {
        $last = error_get_last();
        $detail = isset($last['message']) ? ' (' . mb_substr((string) $last['message'], 0, 160) . ')' : '';

        Log::error('Coin-System could not set restrictive permissions on ' . $kind . ' ' . $label . $detail);
    }
}
