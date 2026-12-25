<?php

namespace CoinSystem\Services\Backup;

use CoinSystem\Models\UpdateBackup;
use CoinSystem\Services\Settings\SettingsRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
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

        $tables = $this->coinTables();

        if ($tables === []) {
            $record = UpdateBackup::create([
                'filename' => 'no-coin-tables',
                'bytes' => 0,
                'sha256' => hash('sha256', ''),
                'version_from' => (string) config('coin-system.version', '0.1.0'),
                'version_to' => $versionTo,
                'status' => 'ok',
                'created_at' => now('UTC'),
            ]);

            return $record;
        }

        $this->guardDisk($tables);

        $dir = storage_path('app/coin-system/backups');
        File::ensureDirectoryExists($dir, 0700);

        $filename = 'coin-' . now('UTC')->format('Ymd-His') . '.sql.gz';
        $path = $dir . DIRECTORY_SEPARATOR . $filename;

        $record = UpdateBackup::create([
            'filename' => $filename,
            'bytes' => 0,
            'sha256' => str_repeat('0', 64),
            'version_from' => (string) config('coin-system.version', '0.1.0'),
            'version_to' => $versionTo,
            'status' => 'running',
            'created_at' => now('UTC'),
        ]);

        $defaultsFile = null;
        $tmpDump = tempnam(sys_get_temp_dir(), 'coin-dump-');

        try {
            [$defaultsFile, $args] = $this->buildCommand($tables, $tmpDump);

            $process = new Process($args);
            $process->setTimeout(600);
            $stderr = '';

            $process->run(function (string $type, string $buffer) use ($tmpDump, &$stderr): void {
                if ($type === Process::OUT) {
                    file_put_contents($tmpDump, $buffer, FILE_APPEND);
                } else {
                    $stderr .= $buffer;
                }
            });

            if (! $process->isSuccessful() || ! is_file($tmpDump) || filesize($tmpDump) === 0) {
                throw new RuntimeException('Database dump failed (exit ' . $process->getExitCode() . '): ' . trim($stderr));
            }

            $contents = file_get_contents($tmpDump);
            if (! str_contains($contents, 'CREATE TABLE `coin_')) {
                throw new RuntimeException('Dump does not contain coin tables.');
            }

            $this->gzip($tmpDump, $path);
            $bytes = filesize($path);
            $sha = hash_file('sha256', $path);

            $record->forceFill([
                'bytes' => $bytes,
                'sha256' => $sha,
                'status' => 'ok',
            ])->save();

            $this->prune($keepFiles, $keepDays, $maxBytes);

            return $record;
        } catch (\Throwable $exception) {
            Log::error('Coin backup failed: ' . $exception->getMessage());
            $record->forceFill(['status' => 'failed', 'error' => $exception->getMessage()])->save();
            @unlink($path);

            throw $exception instanceof RuntimeException ? $exception : new RuntimeException($exception->getMessage(), 0, $exception);
        } finally {
            if ($defaultsFile && is_file($defaultsFile)) {
                @unlink($defaultsFile);
            }
            if (is_file($tmpDump)) {
                @unlink($tmpDump);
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

    /** @return array{0: ?string, 1: string[]} */
    private function buildCommand(array $tables, string $tmpDump): array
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

        $defaultsFile = tempnam(sys_get_temp_dir(), 'coin-my-');
        file_put_contents($defaultsFile, $defaults);
        chmod($defaultsFile, 0600);

        $args = [
            $binary,
            '--defaults-extra-file=' . $defaultsFile,
            '--single-transaction',
            '--quick',
            '--skip-lock-tables',
            '--no-tablespaces',
            '--hex-blob',
            '--default-character-set=utf8mb4',
            (string) $connection['database'],
            ...$tables,
        ];

        return [$defaultsFile, $args];
    }

    private function gzip(string $source, string $target): void
    {
        $in = fopen($source, 'rb');
        $out = gzopen($target, 'wb9');

        if (! $in || ! $out) {
            throw new RuntimeException('Could not open backup streams.');
        }

        while (! feof($in)) {
            $chunk = fread($in, 1024 * 1024);
            if ($chunk === false) {
                break;
            }
            gzwrite($out, $chunk);
        }

        fclose($in);
        gzclose($out);
    }

    private function guardDisk(array $tables): void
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

    private function prune(int $keepFiles, int $keepDays, int $maxBytes): void
    {
        $backups = UpdateBackup::query()->where('status', 'ok')->orderByDesc('id')->get();
        $total = 0;
        $kept = 0;

        foreach ($backups as $backup) {
            $kept++;
            $total += (int) $backup->bytes;
            $path = storage_path('app/coin-system/backups/' . $backup->filename);
            $tooOld = $backup->created_at && $backup->created_at->lt(now('UTC')->subDays($keepDays));
            $tooMany = $kept > $keepFiles;
            $tooLarge = $total > $maxBytes && $kept > 1;

            if ($tooOld || $tooMany || $tooLarge) {
                if (is_file($path)) {
                    @unlink($path);
                }
                $backup->delete();
            }
        }
    }
}
