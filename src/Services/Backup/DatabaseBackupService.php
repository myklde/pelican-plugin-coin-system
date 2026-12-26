<?php

namespace CoinSystem\Services\Backup;

use CoinSystem\Models\UpdateBackup;
use CoinSystem\Services\Settings\SettingsRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class DatabaseBackupService
{
    public function __construct(private readonly SettingsRepository $settings) {}

    public function backup(string $reason = 'manual', ?string $versionTo = null): UpdateBackup
    {
        $keepFiles = max(1, $this->settings->int('backup.keep_files', 5));
        $keepDays = max(1, $this->settings->int('backup.keep_days', 30));
        $maxBytes = max(1024 * 1024, $this->settings->int('backup.max_bytes', 200 * 1024 * 1024));
        $versionFrom = (string) config('coin-system.version', '0.1.0');

        $record = null;
        $path = null;
        $defaultsFile = null;
        $tmpDump = null;

        try {
            $tables = $this->coinTables();

            if ($tables === []) {
                return UpdateBackup::create([
                    'filename' => 'no-coin-tables',
                    'bytes' => 0,
                    'sha256' => hash('sha256', ''),
                    'version_from' => $versionFrom,
                    'version_to' => $versionTo,
                    'status' => 'ok',
                    'created_at' => now('UTC'),
                ]);
            }

            $this->guardDisk($tables);

            $baseDir = storage_path('app/coin-system');
            $this->ensurePrivateDirectory($baseDir, 'backup base directory');

            $dir = $baseDir . DIRECTORY_SEPARATOR . 'backups';
            $this->ensurePrivateDirectory($dir, 'backup directory');

            $tmpDir = $baseDir . DIRECTORY_SEPARATOR . 'tmp';
            $this->ensurePrivateDirectory($tmpDir, 'temporary backup directory');

            $filename = 'coin-' . now('UTC')->format('Ymd-His') . '-' . substr(bin2hex(random_bytes(3)), 0, 6) . '.sql.gz';
            $path = $dir . DIRECTORY_SEPARATOR . $filename;

            $record = UpdateBackup::create([
                'filename' => $filename,
                'bytes' => 0,
                'sha256' => str_repeat('0', 64),
                'version_from' => $versionFrom,
                'version_to' => $versionTo,
                'status' => 'running',
                'created_at' => now('UTC'),
            ]);

            $tmpDump = $tmpDir . DIRECTORY_SEPARATOR . 'coin-dump-' . bin2hex(random_bytes(8)) . '.sql';
            $this->restrictDirectory($tmpDir, 'temporary backup directory');
            $this->writePrivateFile($tmpDump, '', 'temporary database dump');

            [$defaultsFile, $args] = $this->buildCommand($tables, $tmpDump);

            $process = new Process($args);
            $process->setTimeout(600);
            $stderr = '';
            $marker = 'CREATE TABLE `coin_';
            $markerTail = '';
            $sawCoinTable = false;

            $process->run(function (string $type, string $buffer) use ($tmpDump, &$stderr, &$markerTail, &$sawCoinTable, $marker): void {
                if ($type === Process::OUT) {
                    $window = $markerTail . $buffer;
                    if (str_contains($window, $marker)) {
                        $sawCoinTable = true;
                    }
                    $markerTail = substr($window, -strlen($marker));

                    if (File::append($tmpDump, $buffer) === false) {
                        throw new RuntimeException('Could not write database dump output to temporary file.');
                    }
                } else {
                    $stderr .= $buffer;
                }
            });

            $dumpBytes = File::size($tmpDump);

            if (! $process->isSuccessful() || $dumpBytes <= 0) {
                throw new RuntimeException('Database dump failed (exit ' . $process->getExitCode() . '): ' . mb_substr(trim($stderr), 0, 500));
            }

            $this->restrictFile($tmpDump, 'temporary database dump');

            if (! $sawCoinTable) {
                throw new RuntimeException('Dump does not contain coin tables.');
            }

            $this->gzip($tmpDump, $path);

            $bytes = File::size($path);
            $sha = File::hash($path, 'sha256');

            if ($sha === false) {
                throw new RuntimeException('Could not read completed backup file.');
            }

            $record->forceFill([
                'bytes' => $bytes,
                'sha256' => $sha,
                'status' => 'ok',
            ])->save();

            $this->prune($keepFiles, $keepDays, $maxBytes);

            return $record;
        } catch (\Throwable $exception) {
            $error = mb_substr($exception->getMessage(), 0, 1000);
            Log::error('Coin backup failed: ' . $error);

            if ($record !== null) {
                $record->forceFill(['status' => 'failed', 'error' => $error])->save();
            } else {
                try {
                    if (Schema::hasTable('coin_update_backups')) {
                        UpdateBackup::create([
                            'filename' => 'failed-backup',
                            'bytes' => 0,
                            'sha256' => str_repeat('0', 64),
                            'version_from' => $versionFrom,
                            'version_to' => $versionTo,
                            'status' => 'failed',
                            'error' => $error,
                            'created_at' => now('UTC'),
                        ]);
                    }
                } catch (\Throwable) {
                    // Database may be unavailable; the original failure is logged above.
                }
            }

            if ($path !== null) {
                $this->deleteTemporaryFile($path, 'incomplete backup archive');
            }

            throw $exception instanceof RuntimeException ? $exception : new RuntimeException($error, 0, $exception);
        } finally {
            if ($defaultsFile !== null) {
                $this->deleteTemporaryFile($defaultsFile, 'temporary database credentials file');
            }

            if ($tmpDump !== null) {
                $this->deleteTemporaryFile($tmpDump, 'temporary database dump');
            }
        }
    }

    public function latestSuccessful(): ?UpdateBackup
    {
        return UpdateBackup::query()->where('status', 'ok')->latest('id')->first();
    }

    /** @return string[] */
    public function coinTables(): array
    {
        $rows = DB::select("SHOW TABLES LIKE 'coin\\_%'");

        return array_map(fn ($row): string => (string) array_values((array) $row)[0], $rows);
    }

    protected function ensurePrivateDirectory(string $path, string $label = 'directory'): void
    {
        BackupFileSecurity::ensurePrivateDirectory($path, $label);
    }

    protected function restrictDirectory(string $path, string $label = 'directory'): void
    {
        BackupFileSecurity::restrictDirectory($path, $label);
    }

    protected function restrictFile(string $path, string $label = 'file'): void
    {
        BackupFileSecurity::restrictFile($path, $label);
    }

    protected function writePrivateFile(string $path, string $contents, string $label = 'file'): void
    {
        BackupFileSecurity::writePrivateFile($path, $contents, $label);
    }

    protected function movePrivateFile(string $source, string $target, string $label = 'file'): void
    {
        BackupFileSecurity::movePrivateFile($source, $target, $label);
    }

    protected function deleteTemporaryFile(string $path, string $label = 'temporary file'): bool
    {
        return BackupFileSecurity::removeFile($path, $label);
    }

    /** @return array{0: ?string, 1: string[]} */
    protected function buildCommand(array $tables, string $tmpDump): array
    {
        $binary = (new ExecutableFinder())->find('mariadb-dump') ?? (new ExecutableFinder())->find('mysqldump');

        if (! $binary) {
            throw new RuntimeException('No mariadb-dump or mysqldump binary found.');
        }

        $connection = config('database.connections.' . config('database.default'));
        $defaults = "[client]\n";
        $defaults .= 'user="' . addslashes((string) ($connection['username'] ?? '')) . "\"\n";
        $defaults .= 'password="' . addslashes((string) ($connection['password'] ?? '')) . "\"\n";

        if (! empty($connection['unix_socket'])) {
            $defaults .= 'socket="' . addslashes((string) $connection['unix_socket']) . "\"\n";
        } else {
            $defaults .= 'host="' . addslashes((string) ($connection['host'] ?? '127.0.0.1')) . "\"\n";
            $defaults .= 'port=' . (int) ($connection['port'] ?? 3306) . "\n";
        }

        $tmpDir = storage_path('app/coin-system') . DIRECTORY_SEPARATOR . 'tmp';
        $this->ensurePrivateDirectory($tmpDir, 'temporary backup directory');
        $defaultsFile = $tmpDir . DIRECTORY_SEPARATOR . 'coin-my-' . bin2hex(random_bytes(8)) . '.cnf';

        try {
            $this->writePrivateFile($defaultsFile, $defaults, 'temporary database credentials file');
        } catch (\Throwable $exception) {
            $this->deleteTemporaryFile($defaultsFile, 'temporary database credentials file');
            throw $exception;
        }

        $args = [
            $binary,
            '--defaults-extra-file=' . $defaultsFile,
            '--single-transaction',
            '--quick',
            '--skip-lock-tables',
            '--no-tablespaces',
            '--hex-blob',
            '--default-character-set=utf8mb4',
            (string) ($connection['database'] ?? ''),
            ...$tables,
        ];

        return [$defaultsFile, $args];
    }

    protected function gzip(string $source, string $target): void
    {
        $temporaryTarget = dirname($target) . DIRECTORY_SEPARATOR . '.coin-archive-' . bin2hex(random_bytes(8)) . '.tmp';

        try {
            $this->writePrivateFile($temporaryTarget, '', 'temporary backup archive');
            $this->restrictFile($temporaryTarget, 'temporary backup archive');

            $context = deflate_init(ZLIB_ENCODING_GZIP, ['level' => 9]);

            if ($context === false) {
                throw new RuntimeException('Could not initialize compressed backup stream.');
            }

            $appendCompressed = function (string $data) use ($temporaryTarget): void {
                if ($data === '') {
                    return;
                }

                if (File::append($temporaryTarget, $data) === false) {
                    throw new RuntimeException('Could not write compressed backup file.');
                }
            };

            foreach (File::lines($source) as $line) {
                $compressed = deflate_add($context, $line . "\n", ZLIB_NO_FLUSH);

                if ($compressed === false) {
                    throw new RuntimeException('Could not compress temporary database dump.');
                }

                $appendCompressed($compressed);
            }

            $final = deflate_add($context, '', ZLIB_FINISH);

            if ($final === false) {
                throw new RuntimeException('Could not finish compressed backup file.');
            }

            $appendCompressed($final);
            $this->restrictFile($temporaryTarget, 'temporary backup archive');

            if (File::exists($target)) {
                throw new RuntimeException('Backup target already exists.');
            }

            $this->movePrivateFile($temporaryTarget, $target, 'backup archive');
            $this->restrictFile($target, 'backup archive');
        } catch (\Throwable $exception) {
            $this->deleteTemporaryFile($temporaryTarget, 'temporary backup archive');
            $this->deleteTemporaryFile($target, 'incomplete backup archive');

            throw $exception;
        }
    }

    protected function guardDisk(array $tables): void
    {
        $size = 0;
        foreach ($tables as $table) {
            $row = DB::selectOne('SELECT ROUND((data_length + index_length) / 1024 / 1024) AS mb FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', [$table]);
            $size += (int) ($row?->mb ?? 0);
        }

        $free = @disk_free_space(storage_path('app'));
        $required = max(100 * 1024 * 1024, ($size + 1) * 3 * 1024 * 1024);

        if ($free !== false && $free < $required) {
            throw new RuntimeException('Insufficient disk for backup: need ' . (int) ($required / 1024 / 1024) . ' MB.');
        }
    }

    protected function prune(int $keepFiles, int $keepDays, int $maxBytes): void
    {
        $backups = UpdateBackup::query()->where('status', 'ok')->orderByDesc('id')->get();
        $total = 0;
        $kept = 0;

        foreach ($backups as $backup) {
            $kept++;
            $total += (int) $backup->bytes;
            $filename = basename((string) $backup->filename);
            $path = storage_path('app/coin-system/backups/' . $filename);
            $tooOld = $backup->created_at && $backup->created_at->lt(now('UTC')->subDays($keepDays));
            $tooMany = $kept > $keepFiles;
            $tooLarge = $total > $maxBytes && $kept > 1;

            if ($tooOld || $tooMany || $tooLarge) {
                if (is_file($path) && ! $this->deleteTemporaryFile($path, 'expired backup archive')) {
                    continue;
                }

                $backup->delete();
            }
        }
    }
}
