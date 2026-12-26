<?php

namespace CoinSystem\Services\Backup;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Explicit, verifiable file permissions for backup and snapshot material.
 *
 * Filesystem mutations go through an on-demand Laravel local Storage disk with
 * an explicit private/public visibility map. The resulting POSIX modes are
 * verified separately so permission failures fail closed.
 */
final class BackupFileSecurity
{
    private const PERMISSIONS = [
        'file' => [
            'public' => 0644,
            'private' => 0600,
        ],
        'dir' => [
            'public' => 0755,
            'private' => 0700,
        ],
    ];

    public static function ensurePrivateDirectory(string $path, string $label = 'directory'): void
    {
        $path = rtrim($path, DIRECTORY_SEPARATOR);

        if ($path === '' || basename($path) === '') {
            throw new RuntimeException('Could not create private ' . $label . '.');
        }

        try {
            $disk = self::localDisk(dirname($path), 'private');

            if (! $disk->makeDirectory(basename($path))) {
                throw new RuntimeException('Could not create private ' . $label . '.');
            }
        } catch (\Throwable $exception) {
            Log::error('Coin-System could not create private ' . $label . '.');

            throw $exception instanceof RuntimeException
                ? $exception
                : new RuntimeException('Could not create private ' . $label . '.', 0, $exception);
        }

        self::restrictDirectory($path, $label);
    }

    public static function restrictDirectory(string $path, string $label = 'directory'): void
    {
        if (! File::isDirectory($path)) {
            throw new RuntimeException('Private ' . $label . ' does not exist.');
        }

        if (self::mode($path) === 0700) {
            return;
        }

        try {
            $disk = self::localDisk(dirname($path), 'private');

            if (! $disk->setVisibility(basename($path), 'private')) {
                throw new RuntimeException('Could not restrict permissions on ' . $label . '.');
            }
        } catch (\Throwable $exception) {
            self::logPermissionFailure('directory', $label);

            throw new RuntimeException('Could not restrict permissions on ' . $label . '.', 0, $exception);
        }

        self::verifyMode($path, 0700, 'directory', $label, 'Could not verify private permissions on ' . $label . '.');
    }

    public static function restrictFile(string $path, string $label = 'file'): void
    {
        if (! File::isFile($path)) {
            throw new RuntimeException('Private ' . $label . ' does not exist.');
        }

        if (self::mode($path) === 0600) {
            return;
        }

        try {
            $disk = self::localDisk(dirname($path), 'private');

            if (! $disk->setVisibility(basename($path), 'private')) {
                throw new RuntimeException('Could not restrict permissions on ' . $label . '.');
            }
        } catch (\Throwable $exception) {
            self::logPermissionFailure('file', $label);

            throw new RuntimeException('Could not restrict permissions on ' . $label . '.', 0, $exception);
        }

        self::verifyMode($path, 0600, 'file', $label, 'Could not verify private permissions on ' . $label . '.');
    }

    public static function setPublicFile(string $path, string $label = 'restored plugin file'): void
    {
        if (! File::isFile($path)) {
            throw new RuntimeException('Restored plugin file does not exist.');
        }

        if (self::mode($path) === 0644) {
            return;
        }

        try {
            $disk = self::localDisk(dirname($path), 'public');

            if (! $disk->setVisibility(basename($path), 'public')) {
                throw new RuntimeException('Could not set permissions on restored plugin file.');
            }
        } catch (\Throwable $exception) {
            self::logPermissionFailure('file', $label);

            throw new RuntimeException('Could not set permissions on restored plugin file.', 0, $exception);
        }

        self::verifyMode($path, 0644, 'file', $label, 'Could not set permissions on restored plugin file.');
    }

    public static function writePrivateFile(string $path, string $contents, string $label = 'file'): void
    {
        self::writePrivateAtomically(
            $path,
            $label,
            static fn (FilesystemAdapter $disk, string $temporaryName): bool => $disk->put($temporaryName, $contents, ['visibility' => 'private'])
        );
    }

    /** @param resource $stream */
    public static function writePrivateStream(string $path, $stream, string $label = 'file'): void
    {
        self::writePrivateAtomically(
            $path,
            $label,
            static fn (FilesystemAdapter $disk, string $temporaryName): bool => $disk->writeStream($temporaryName, $stream, ['visibility' => 'private'])
        );
    }

    public static function movePrivateFile(string $source, string $target, string $label = 'file'): void
    {
        if (dirname($source) !== dirname($target)) {
            throw new RuntimeException('Private move must stay within one directory.');
        }

        $directory = dirname($source);
        $sourceName = basename($source);
        $targetName = basename($target);

        try {
            $disk = self::localDisk($directory, 'private');

            if (! $disk->exists($sourceName)) {
                throw new RuntimeException('Could not move ' . $label . ' into place.');
            }

            if ($disk->exists($targetName)) {
                throw new RuntimeException($label . ' target already exists.');
            }

            if (! $disk->move($sourceName, $targetName)) {
                throw new RuntimeException('Could not move ' . $label . ' into place.');
            }
        } catch (\Throwable $exception) {
            throw $exception instanceof RuntimeException
                ? $exception
                : new RuntimeException('Could not move ' . $label . ' into place.', 0, $exception);
        }

        self::restrictFile($target, $label);
    }

    public static function readPrivateFile(string $path): string
    {
        if (! File::isFile($path)) {
            throw new RuntimeException('Could not read ' . basename($path) . '.');
        }

        $disk = self::localDisk(dirname($path), 'private');
        $contents = $disk->get(basename($path));

        if (! is_string($contents)) {
            throw new RuntimeException('Could not read ' . basename($path) . '.');
        }

        return $contents;
    }

    /** @return resource */
    public static function readPrivateStream(string $path)
    {
        if (! File::isFile($path)) {
            throw new RuntimeException('Could not open ' . basename($path) . '.');
        }

        $disk = self::localDisk(dirname($path), 'private');
        $stream = $disk->readStream(basename($path));

        if (! is_resource($stream)) {
            throw new RuntimeException('Could not open ' . basename($path) . '.');
        }

        return $stream;
    }

    public static function removeFile(string $path, string $label = 'temporary file'): bool
    {
        if (! File::exists($path)) {
            return true;
        }

        try {
            $directory = dirname($path);

            if (! File::isDirectory($directory)) {
                Log::warning('Coin-System could not remove ' . $label . '.');

                return false;
            }

            $disk = self::localDisk($directory, 'private');
            $disk->delete(basename($path));
        } catch (\Throwable) {
            Log::warning('Coin-System could not remove ' . $label . '.');

            return false;
        }

        if (File::exists($path)) {
            Log::warning('Coin-System could not remove ' . $label . '.');

            return false;
        }

        return true;
    }

    /**
     * @param  callable(FilesystemAdapter, string): bool  $writer
     */
    private static function writePrivateAtomically(string $path, string $label, callable $writer): void
    {
        $directory = dirname($path);

        if (! File::isDirectory($directory)) {
            throw new RuntimeException('Could not write ' . $label . '.');
        }

        $disk = self::localDisk($directory, 'private');
        $name = basename($path);
        $temporaryName = '.coin-private-' . bin2hex(random_bytes(8));
        $temporaryPath = $directory . DIRECTORY_SEPARATOR . $temporaryName;

        try {
            if (! $writer($disk, $temporaryName)) {
                throw new RuntimeException('Could not write ' . $label . '.');
            }

            self::restrictFile($temporaryPath, 'temporary ' . $label);

            if (! $disk->move($temporaryName, $name)) {
                throw new RuntimeException('Could not move ' . $label . ' into place.');
            }

            self::restrictFile($path, $label);
        } catch (\Throwable $exception) {
            try {
                if ($disk->exists($temporaryName)) {
                    $disk->delete($temporaryName);
                }
            } catch (\Throwable) {
                // Preserve the original write failure.
            }

            throw $exception instanceof RuntimeException
                ? $exception
                : new RuntimeException($exception->getMessage(), 0, $exception);
        }
    }

    private static function localDisk(string $root, string $visibility): FilesystemAdapter
    {
        $disk = Storage::build([
            'driver' => 'local',
            'root' => $root,
            'visibility' => $visibility,
            'directory_visibility' => $visibility,
            'permissions' => self::PERMISSIONS,
            'serve' => false,
            'throw' => true,
        ]);

        if (! $disk instanceof FilesystemAdapter) {
            throw new RuntimeException('Could not initialize private storage disk.');
        }

        return $disk;
    }

    private static function mode(string $path): ?int
    {
        clearstatcache(true, $path);
        $perms = @fileperms($path);

        return $perms === false ? null : ($perms & 0777);
    }

    private static function verifyMode(string $path, int $expected, string $kind, string $label, string $message): void
    {
        if (self::mode($path) !== $expected) {
            self::logPermissionFailure($kind, $label);

            throw new RuntimeException($message);
        }
    }

    private static function logPermissionFailure(string $kind, string $label): void
    {
        $last = error_get_last();
        $detail = isset($last['message']) ? ' (' . mb_substr((string) $last['message'], 0, 160) . ')' : '';

        Log::error('Coin-System could not set restrictive permissions on ' . $kind . ' ' . $label . $detail);
    }
}
