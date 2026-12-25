<?php

namespace CoinSystem\Services\Backup;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use ZipArchive;

class SnapshotService
{
    public function __construct(private readonly DatabaseBackupService $databaseBackup) {}

    /**
     * Create a versioned, self-verifying snapshot containing plugin source,
     * a source archive, a coin-table dump, panel environment, manifest and
     * checksums.
     *
     * @return array{path: string, manifest: array<string, mixed>}
     */
    public function create(string $label = 'manual'): array
    {
        $version = $this->pluginVersion();
        $root = $this->root();
        File::ensureDirectoryExists($root, 0700);

        $safeLabel = Str::slug($label) ?: 'manual';
        $name = now('UTC')->format('Ymd\THis\Z') . '_v' . $version . '_' . $safeLabel;
        $path = $root . DIRECTORY_SEPARATOR . $name;

        if (File::exists($path)) {
            $path .= '-' . Str::lower(Str::random(4));
        }

        $tmp = $path . '.tmp';
        File::deleteDirectory($tmp);
        File::ensureDirectoryExists($tmp, 0700);

        $pluginPath = plugin_path('coin-system');
        $pluginManifest = $pluginPath . '/plugin.json';

        if (! is_file($pluginManifest)) {
            throw new RuntimeException('Plugin manifest not found at ' . $pluginManifest);
        }

        $versionBefore = $this->pluginVersion();
        $this->guardDisk($pluginPath);

        try {
            File::copyDirectory($pluginPath, $tmp . '/plugin');
            $versionAfter = $this->pluginVersion();

            if ($versionBefore !== $versionAfter) {
                throw new RuntimeException('Plugin changed while the snapshot was being created.');
            }

            $sourceZip = $tmp . '/coin-system-src-v' . $version . '.zip';
            $this->zipDirectory($pluginPath, $sourceZip);

            $backup = $this->databaseBackup->backup('snapshot:' . $safeLabel, $version);
            $dumpName = null;
            $dumpHash = null;
            $dumpBytes = 0;

            if ($backup->filename !== 'no-coin-tables') {
                $sourceDump = storage_path('app/coin-system/backups/' . $backup->filename);
                if (! is_file($sourceDump)) {
                    throw new RuntimeException('Database backup file not found after creation.');
                }

                File::copy($sourceDump, $tmp . '/coin-tables.sql.gz');
                chmod($tmp . '/coin-tables.sql.gz', 0600);
                $dumpName = 'coin-tables.sql.gz';
                $dumpHash = hash_file('sha256', $tmp . '/coin-tables.sql.gz');
                $dumpBytes = filesize($tmp . '/coin-tables.sql.gz') ?: 0;
            }

            $envSource = base_path('.env');
            if (is_file($envSource)) {
                File::copy($envSource, $tmp . '/panel.env');
                chmod($tmp . '/panel.env', 0600);
            }

            $build = $this->buildInfo();
            $manifest = [
                'format' => 'coin-system-snapshot-v1',
                'version' => $version,
                'release_version' => (string) ($build['version'] ?? $version),
                'built_at' => $build['built_at'] ?? null,
                'label' => $safeLabel,
                'created_at' => now('UTC')->toIso8601String(),
                'panel_version' => (string) config('app.version', 'unknown'),
                'php_version' => PHP_VERSION,
                'database' => (string) DB::connection()->getDatabaseName(),
                'git_commit' => $this->gitValue(['rev-parse', 'HEAD']) ?? ($build['git_commit'] ?? null),
                'git_tag' => $this->gitValue(['describe', '--tags', '--exact-match']) ?? ($build['git_tag'] ?? null),
                'source_archive' => basename($sourceZip),
                'source_sha256' => hash_file('sha256', $sourceZip),
                'database_dump' => $dumpName,
                'database_dump_sha256' => $dumpHash,
                'database_dump_bytes' => $dumpBytes,
                'database_backup_id' => $backup->id,
                'tables' => $this->tableSummary(),
                'counts_note' => 'Counts are captured after the transaction-consistent dump. Live writes after the dump can change the database, so the dump checksum and financial sums are the authoritative restore evidence.',
                'migrations' => $this->pluginMigrations(),
                'env_file' => is_file($tmp . '/panel.env') ? 'panel.env' : null,
            ];

            File::put($tmp . '/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
            File::put($tmp . '/README.txt', $this->readme($manifest));
            $this->writeChecksums($tmp);
            $verification = $this->verify($tmp);

            if (! $verification['ok']) {
                $failed = implode('; ', array_map(
                    fn (array $check): string => $check['name'] . ': ' . $check['detail'],
                    array_values(array_filter($verification['checks'], fn (array $check): bool => ! $check['ok']))
                ));
                throw new RuntimeException('Snapshot self-verification failed: ' . $failed);
            }

            if (! File::moveDirectory($tmp, $path)) {
                throw new RuntimeException('Could not move snapshot into its final directory.');
            }

            chmod($path, 0700);

            return ['path' => $path, 'manifest' => $manifest];
        } catch (\Throwable $exception) {
            File::deleteDirectory($tmp);

            throw $exception instanceof RuntimeException ? $exception : new RuntimeException($exception->getMessage(), 0, $exception);
        }
    }

    /** @return array{ok: bool, path: string, checks: array<int, array{name: string, ok: bool, detail: string}>} */
    public function verify(string $path): array
    {
        $path = $this->resolvePath($path);
        $checks = [];

        $add = function (string $name, bool $ok, string $detail = '') use (&$checks): void {
            $checks[] = ['name' => $name, 'ok' => $ok, 'detail' => $detail];
        };

        $add('Snapshot directory exists', File::isDirectory($path), $path);
        $add('Plugin source exists', File::isDirectory($path . '/plugin/src'));
        $add('Manifest exists', File::isFile($path . '/manifest.json'));
        $add('Checksums exist', File::isFile($path . '/CHECKSUMS.sha256'));
        $add('README exists', File::isFile($path . '/README.txt'));

        $manifest = $this->readManifest($path);
        $add('Manifest is valid JSON', $manifest !== null);

        if ($manifest !== null) {
            $add('Plugin version matches manifest', $this->pluginVersionFrom($path . '/plugin/plugin.json') === (string) ($manifest['version'] ?? ''));
            $source = $path . '/' . (string) ($manifest['source_archive'] ?? '');
            $add('Source archive exists', is_file($source));
            $add('Source archive checksum', is_file($source) && hash_file('sha256', $source) === ($manifest['source_sha256'] ?? null));

            if (is_file($source)) {
                $zip = new ZipArchive();
                $opened = $zip->open($source, ZipArchive::CHECKCONS);
                $add('Source archive opens cleanly', $opened === true && $zip->numFiles > 0, 'files=' . ($opened === true ? $zip->numFiles : 0));
                if ($opened === true) {
                    $zip->close();
                }
            }

            $dump = $manifest['database_dump'] ?? null;
            if (is_string($dump) && $dump !== '') {
                $dumpPath = $path . '/' . $dump;
                $add('Database dump exists', is_file($dumpPath));
                $add('Database dump checksum', is_file($dumpPath) && hash_file('sha256', $dumpPath) === ($manifest['database_dump_sha256'] ?? null));
                $add('Database dump gzip opens', $this->gzipValid($dumpPath));
                $add('Database dump contains coin tables', $this->gzipContainsCoinTable($dumpPath));
            } else {
                $add('Database dump not applicable', true, 'No coin tables existed at snapshot time.');
            }

            if (($manifest['env_file'] ?? null) !== null) {
                $envPath = $path . '/' . $manifest['env_file'];
                $add('Panel environment copy exists', is_file($envPath));
                $add('Panel environment is private', is_file($envPath) && (fileperms($envPath) & 0777) <= 0600);
            }
        }

        $checksums = $this->verifyChecksums($path);
        $add('All checksums match', $checksums['ok'], $checksums['detail']);

        return ['ok' => ! in_array(false, array_column($checks, 'ok'), true), 'path' => $path, 'checks' => $checks];
    }

    public function root(): string
    {
        return storage_path('app/coin-system/snapshots');
    }

    private function resolvePath(string $path): string
    {
        if (is_dir($path)) {
            return rtrim($path, DIRECTORY_SEPARATOR);
        }

        $candidate = $this->root() . DIRECTORY_SEPARATOR . $path;
        if (is_dir($candidate)) {
            return rtrim($candidate, DIRECTORY_SEPARATOR);
        }

        throw new RuntimeException('Snapshot directory not found: ' . $path);
    }

    private function pluginVersion(): string
    {
        return $this->pluginVersionFrom(plugin_path('coin-system', 'plugin.json'));
    }

    private function pluginVersionFrom(string $manifest): string
    {
        if (! is_file($manifest)) {
            return 'unknown';
        }

        try {
            return (string) (json_decode((string) file_get_contents($manifest), true, 512, JSON_THROW_ON_ERROR)['version'] ?? 'unknown');
        } catch (\Throwable) {
            return 'unknown';
        }
    }

    private function guardDisk(string $pluginPath): void
    {
        $sourceBytes = 0;
        foreach (File::allFiles($pluginPath) as $file) {
            $sourceBytes += $file->getSize();
        }

        $free = @disk_free_space(storage_path('app'));
        $required = max(100 * 1024 * 1024, $sourceBytes * 4 + 20 * 1024 * 1024);

        if ($free !== false && $free < $required) {
            throw new RuntimeException('Insufficient disk for snapshot: need ' . (int) ($required / 1024 / 1024) . ' MB.');
        }
    }

    private function zipDirectory(string $source, string $target): void
    {
        $zip = new ZipArchive();
        if ($zip->open($target, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create source archive.');
        }

        foreach (File::allFiles($source) as $file) {
            $relative = str_replace('\\', '/', $file->getRelativePathname());
            if (Str::startsWith($relative, ['.git/', 'vendor/', 'node_modules/'])) {
                continue;
            }
            $zip->addFile($file->getPathname(), 'coin-system/' . $relative);
        }

        if (! $zip->close()) {
            throw new RuntimeException('Could not finish source archive.');
        }
    }

    /** @return array<string, mixed> */
    private function tableSummary(): array
    {
        $tables = $this->databaseBackup->coinTables();
        $summary = [];

        foreach ($tables as $table) {
            $row = ['rows' => (int) DB::table($table)->count()];
            if ($table === 'coin_wallets') {
                $row['regular_micros'] = (int) DB::table($table)->sum('regular_micros');
                $row['bonus_micros'] = (int) DB::table($table)->sum('bonus_micros');
            }
            if ($table === 'coin_ledger_entries') {
                $row['amount_micros'] = (int) DB::table($table)->sum('amount_micros');
            }
            if ($table === 'coin_billing_charges') {
                $row['total_micros'] = (int) DB::table($table)->sum('total_micros');
            }
            if ($table === 'coin_update_backups') {
                $row['runtime_log'] = true;
            }
            $summary[$table] = $row;
        }

        return $summary;
    }

    /** @return string[] */
    private function pluginMigrations(): array
    {
        $files = File::files(plugin_path('coin-system', 'database/migrations'));
        $names = array_map(fn ($file): string => $file->getBasename('.php'), $files);

        return DB::table('migrations')->whereIn('migration', $names)->orderBy('id')->pluck('migration')->all();
    }

    /** @return array<string, mixed>|null */
    private function buildInfo(): ?array
    {
        $path = plugin_path('coin-system', 'BUILD-INFO.json');
        if (! is_file($path)) {
            return null;
        }

        try {
            return json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return null;
        }
    }

    private function gitValue(array $args): ?string
    {
        $binary = (new ExecutableFinder())->find('git');
        if (! $binary) {
            return null;
        }

        $process = new Process([$binary, '-C', base_path(), ...$args]);
        $process->run();

        return $process->isSuccessful() ? trim($process->getOutput()) ?: null : null;
    }

    private function writeChecksums(string $directory): void
    {
        $lines = [];
        foreach (File::allFiles($directory) as $file) {
            $relative = str_replace('\\', '/', $file->getRelativePathname());
            if ($relative === 'CHECKSUMS.sha256') {
                continue;
            }
            $lines[] = hash_file('sha256', $file->getPathname()) . '  ' . $relative;
        }

        sort($lines);
        File::put($directory . '/CHECKSUMS.sha256', implode("\n", $lines) . "\n");
        chmod($directory . '/CHECKSUMS.sha256', 0600);
    }

    /** @return array{ok: bool, detail: string} */
    private function verifyChecksums(string $directory): array
    {
        $file = $directory . '/CHECKSUMS.sha256';
        if (! is_file($file)) {
            return ['ok' => false, 'detail' => 'CHECKSUMS.sha256 missing'];
        }

        $bad = [];
        $count = 0;
        foreach (preg_split('/\R/', trim((string) file_get_contents($file))) ?: [] as $line) {
            if ($line === '') {
                continue;
            }
            if (! preg_match('/^([a-f0-9]{64})  (.+)$/', $line, $matches)) {
                $bad[] = 'invalid line';
                continue;
            }
            $count++;
            $path = $directory . '/' . $matches[2];
            if (! is_file($path) || ! hash_equals($matches[1], (string) hash_file('sha256', $path))) {
                $bad[] = $matches[2];
            }
        }

        return ['ok' => $bad === [] && $count > 0, 'detail' => $bad === [] ? $count . ' file(s) verified' : 'mismatch: ' . implode(', ', array_slice($bad, 0, 5))];
    }

    private function gzipValid(string $path): bool
    {
        $handle = @gzopen($path, 'rb');
        if ($handle === false) {
            return false;
        }
        $ok = gzread($handle, 1) !== false;
        gzclose($handle);

        return $ok;
    }

    private function gzipContainsCoinTable(string $path): bool
    {
        $handle = @gzopen($path, 'rb');
        if ($handle === false) {
            return false;
        }

        $contents = '';
        while (! gzeof($handle)) {
            $contents .= (string) gzread($handle, 1024 * 1024);
            if (str_contains($contents, 'CREATE TABLE `coin_')) {
                gzclose($handle);

                return true;
            }
        }
        gzclose($handle);

        return false;
    }

    private function readManifest(string $directory): ?array
    {
        $file = $directory . '/manifest.json';
        if (! is_file($file)) {
            return null;
        }

        try {
            return json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return null;
        }
    }

    private function readme(array $manifest): string
    {
        $version = (string) ($manifest['version'] ?? 'unknown');
        $created = (string) ($manifest['created_at'] ?? 'unknown');
        $dump = $manifest['database_dump'] ? 'coin-tables.sql.gz' : 'none (no coin tables at snapshot time)';

        return <<<TXT
Coin-System full snapshot
Version: {$version}
Created: {$created}
Panel: {$manifest['panel_version']}
PHP: {$manifest['php_version']}
Database: {$manifest['database']}
Release version: {$manifest['release_version']}
Git commit: {$manifest['git_commit']}
Git tag: {$manifest['git_tag']}
Built at: {$manifest['built_at']}

Contents:
- plugin/                  complete plugin directory
- coin-system-src-v{$version}.zip
- {$dump}
- panel.env                panel environment (0700 snapshot / 0600 file)
- manifest.json
- CHECKSUMS.sha256

Verify:
  php artisan coin:snapshot:verify "{path}"

Restore code:
  1. Take a fresh coin backup.
  2. Uninstall or disable the plugin through the official Pelican plugin manager.
  3. Replace plugins/coin-system with plugin/ from this snapshot.
  4. chown -R www-data:www-data plugins/coin-system
  5. php artisan p:plugin:install coin-system
  6. php artisan optimize:clear && php artisan queue:restart
  7. php artisan coin:preflight && php artisan coin:selftest && php artisan coin:reconcile

Restore data (last resort only):
  - Take a fresh backup of the current coin tables first.
  - Restore only coin_* tables from coin-tables.sql.gz into the panel database.
  - Never restore over newer ledger data without an explicit decision.
  - Run coin:reconcile afterwards.

Do not overwrite this snapshot. Do not store it inside plugins/coin-system.
TXT;
    }
}
