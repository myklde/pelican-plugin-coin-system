<?php

namespace CoinSystem\Services\Backup;

use Illuminate\Contracts\Filesystem\Filesystem as FilesystemContract;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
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
     * a source archive, a coin-table dump, manifest and checksums.
     *
     * Sensitive environment files, credentials and private keys are excluded.
     *
     * @return array{path: string, manifest: array<string, mixed>}
     */
    public function create(string $label = 'manual'): array
    {
        $pluginPath = plugin_path('coin-system');
        $pluginManifest = $pluginPath . '/plugin.json';

        if (! is_file($pluginManifest)) {
            throw new RuntimeException('Plugin manifest not found at ' . $pluginManifest);
        }

        $version = $this->pluginVersion();
        $versionBefore = $version;
        $this->guardDisk($pluginPath);

        $root = $this->root();
        File::ensureDirectoryExists($root, 0700);
        $this->privateDisk(dirname($root))->setVisibility(basename($root), 'private');

        $safeLabel = Str::slug($label) ?: 'manual';
        $name = now('UTC')->format('Ymd\THis\Z') . '_v' . $version . '_' . $safeLabel;
        $path = $root . DIRECTORY_SEPARATOR . $name;

        if (File::exists($path)) {
            $path .= '-' . Str::lower(Str::random(4));
        }

        $tmp = $path . '.tmp';
        if (File::exists($tmp) && ! File::deleteDirectory($tmp)) {
            throw new RuntimeException('Could not remove stale snapshot temporary directory.');
        }
        File::ensureDirectoryExists($tmp, 0700);
        $tmpDisk = $this->privateDisk($tmp);

        try {
            $this->copyPluginSource($pluginPath, $tmp . '/plugin');
            $versionAfter = $this->pluginVersion();

            if ($versionBefore !== $versionAfter) {
                throw new RuntimeException('Plugin changed while the snapshot was being created.');
            }

            $sourceZip = $tmp . '/coin-system-src-v' . $version . '.zip';
            $this->zipDirectory($pluginPath, $sourceZip);
            $tmpDisk->setVisibility(basename($sourceZip), 'private');

            $backup = $this->databaseBackup->backup('snapshot:' . $safeLabel, $version);
            $dumpName = null;
            $dumpHash = null;
            $dumpBytes = 0;

            if ($backup->filename !== 'no-coin-tables') {
                $sourceDump = storage_path('app/coin-system/backups/' . $backup->filename);
                if (! is_file($sourceDump)) {
                    throw new RuntimeException('Database backup file not found after creation.');
                }

                $dumpPath = $tmp . '/coin-tables.sql.gz';
                if (! File::copy($sourceDump, $dumpPath)) {
                    throw new RuntimeException('Could not copy database dump into snapshot.');
                }
                $tmpDisk->setVisibility('coin-tables.sql.gz', 'private');
                $dumpName = 'coin-tables.sql.gz';
                $dumpHash = hash_file('sha256', $dumpPath);
                $dumpBytes = filesize($dumpPath) ?: 0;

                if ($dumpHash === false) {
                    throw new RuntimeException('Could not checksum database dump.');
                }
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
                'env_file' => null,
            ];

            $tmpDisk->put('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n", ['visibility' => 'private']);
            $tmpDisk->put('README.txt', $this->readme($manifest), ['visibility' => 'private']);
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

            $this->privateDisk($root)->setVisibility(basename($path), 'private');

            return ['path' => $path, 'manifest' => $manifest];
        } catch (\Throwable $exception) {
            if (File::exists($tmp) && ! File::deleteDirectory($tmp)) {
                Log::warning('Coin snapshot cleanup could not remove temporary directory: ' . basename($tmp));
            }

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
            } else {
                $add('No environment file included', ! is_file($path . '/.env') && ! is_file($path . '/panel.env') && ! is_file($path . '/plugin/.env') && ! is_file($path . '/plugin/panel.env'));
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
        foreach (File::allFiles($pluginPath, true) as $file) {
            $sourceBytes += $file->getSize();
        }

        $free = @disk_free_space(storage_path('app'));
        $required = max(100 * 1024 * 1024, $sourceBytes * 4 + 20 * 1024 * 1024);

        if ($free !== false && $free < $required) {
            throw new RuntimeException('Insufficient disk for snapshot: need ' . (int) ($required / 1024 / 1024) . ' MB.');
        }
    }

    private function copyPluginSource(string $source, string $destination): void
    {
        if (! File::isDirectory($source)) {
            throw new RuntimeException('Plugin directory not found: ' . $source);
        }

        File::ensureDirectoryExists($destination, 0700);

        foreach (File::allFiles($source, true) as $file) {
            $relative = str_replace('\\', '/', $file->getRelativePathname());
            if ($this->excludedRelativePath($relative)) {
                continue;
            }

            $target = $destination . '/' . $relative;
            File::ensureDirectoryExists(dirname($target), 0700);

            if (! File::copy($file->getPathname(), $target)) {
                throw new RuntimeException('Could not copy plugin file into snapshot: ' . $relative);
            }
        }
    }

    private function excludedRelativePath(string $relative): bool
    {
        $relative = ltrim(str_replace('\\', '/', $relative), '/');
        if ($relative === '') {
            return true;
        }

        $parts = explode('/', $relative);
        foreach ($parts as $part) {
            if ($part === '' || str_starts_with($part, '.')) {
                return true;
            }

            $lowerPart = strtolower($part);
            if (in_array($lowerPart, ['vendor', 'node_modules'], true)) {
                return true;
            }
        }

        $base = strtolower((string) end($parts));
        if (in_array($base, ['auth.json', 'credentials.json', 'secrets.json', 'composer-auth.json'], true)) {
            return true;
        }

        if (preg_match('/^(id_rsa|id_dsa|id_ecdsa|id_ed25519)(\.|$)/', $base) === 1) {
            return true;
        }

        foreach (['.pem', '.key', '.p12', '.pfx', '.ppk', '.jks', '.keystore', '.kdbx'] as $suffix) {
            if (str_ends_with($base, $suffix)) {
                return true;
            }
        }

        return false;
    }

    private function zipDirectory(string $source, string $target): void
    {
        $zip = new ZipArchive();
        if ($zip->open($target, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create source archive.');
        }

        foreach (File::allFiles($source, true) as $file) {
            $relative = str_replace('\\', '/', $file->getRelativePathname());
            if ($this->excludedRelativePath($relative)) {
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
        foreach (File::allFiles($directory, true) as $file) {
            $relative = str_replace('\\', '/', $file->getRelativePathname());
            if ($relative === 'CHECKSUMS.sha256') {
                continue;
            }
            $hash = hash_file('sha256', $file->getPathname());
            if ($hash === false) {
                throw new RuntimeException('Could not checksum snapshot file: ' . $relative);
            }
            $lines[] = $hash . '  ' . $relative;
        }

        sort($lines);
        $this->privateDisk($directory)->put(
            'CHECKSUMS.sha256',
            implode("\n", $lines) . "\n",
            ['visibility' => 'private']
        );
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
- plugin/                  complete plugin directory (sensitive files excluded)
- coin-system-src-v{$version}.zip
- {$dump}
- manifest.json
- CHECKSUMS.sha256

Sensitive environment files (for example .env), credentials, tokens and private keys are intentionally never copied into snapshots.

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

    private function privateDisk(string $root): FilesystemContract
    {
        return Storage::build([
            'driver' => 'local',
            'root' => $root,
            'visibility' => 'private',
            'throw' => true,
            'permissions' => [
                'file' => ['public' => 0644, 'private' => 0600],
                'dir' => ['public' => 0755, 'private' => 0700],
            ],
        ]);
    }
}
