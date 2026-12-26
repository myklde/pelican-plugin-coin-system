<?php

namespace CoinSystem\Services\Backup;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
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
     * Sensitive environment files, credentials, tokens and private keys are
     * intentionally excluded and never copied into snapshots.
     *
     * @return array{path: string, manifest: array<string, mixed>}
     */
    public function create(string $label = 'manual'): array
    {
        $pluginPath = $this->pluginPath();
        $pluginManifest = $pluginPath . '/plugin.json';

        if (! is_file($pluginManifest)) {
            throw new RuntimeException('Plugin manifest not found at ' . $pluginManifest);
        }

        $version = $this->pluginVersion();
        $versionBefore = $version;
        $this->guardDisk($pluginPath);

        $root = $this->root();
        $this->ensurePrivateDirectory(dirname($root), 'snapshot base directory');
        $this->ensurePrivateDirectory($root, 'snapshot directory');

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
        $this->ensurePrivateDirectory($tmp, 'temporary snapshot directory');

        try {
            $this->copyPluginSource($pluginPath, $tmp . '/plugin');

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

                $dumpTarget = $tmp . '/coin-tables.sql.gz';
                if (! File::copy($sourceDump, $dumpTarget)) {
                    throw new RuntimeException('Could not copy database dump into snapshot.');
                }
                $this->restrictFile($dumpTarget, 'snapshot database dump');

                $dumpName = 'coin-tables.sql.gz';
                $dumpHash = hash_file('sha256', $dumpTarget);
                if ($dumpHash === false) {
                    throw new RuntimeException('Could not checksum snapshot database dump.');
                }
                $dumpBytes = filesize($dumpTarget) ?: 0;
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
            ];

            $this->writePrivateFile($tmp . '/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n", 'snapshot manifest');
            $this->writePrivateFile($tmp . '/README.txt', $this->readme($manifest), 'snapshot README');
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

            $this->restrictDirectory($path, 'snapshot directory');

            return ['path' => $path, 'manifest' => $manifest];
        } catch (\Throwable $exception) {
            if (File::exists($tmp) && ! File::deleteDirectory($tmp)) {
                Log::warning('Coin snapshot cleanup could not remove temporary directory.');
            }

            throw $exception instanceof RuntimeException ? $exception : new RuntimeException($exception->getMessage(), 0, $exception);
        }
    }

    /**
     * Create a code-only rollback snapshot when a database dump is unavailable.
     * This keeps automatic code rollback working without blocking an update.
     *
     * @return array{path: string, manifest: array<string, mixed>}
     */
    public function createCodeOnly(string $label = 'pre-update-code'): array
    {
        $pluginPath = $this->pluginPath();

        if (! is_file($pluginPath . '/plugin.json')) {
            throw new RuntimeException('Plugin manifest not found at ' . $pluginPath . '/plugin.json');
        }

        $version = $this->pluginVersion();
        $root = $this->root();
        $this->ensurePrivateDirectory(dirname($root), 'snapshot base directory');
        $this->ensurePrivateDirectory($root, 'snapshot directory');

        $safeLabel = Str::slug($label) ?: 'pre-update-code';
        $name = now('UTC')->format('Ymd\THis\Z') . '_v' . $version . '_' . $safeLabel;
        $path = $root . DIRECTORY_SEPARATOR . $name;

        if (File::exists($path)) {
            $path .= '-' . Str::lower(Str::random(4));
        }

        $tmp = $path . '.tmp';
        if (File::exists($tmp) && ! File::deleteDirectory($tmp)) {
            throw new RuntimeException('Could not remove stale snapshot temporary directory.');
        }
        $this->ensurePrivateDirectory($tmp, 'temporary snapshot directory');

        try {
            $this->copyPluginSource($pluginPath, $tmp . '/plugin');
            $sourceZip = $tmp . '/coin-system-src-v' . $version . '.zip';
            $this->zipDirectory($pluginPath, $sourceZip);
            $build = $this->buildInfo();

            $manifest = [
                'format' => 'coin-system-snapshot-v1',
                'code_only' => true,
                'version' => $version,
                'release_version' => (string) ($build['version'] ?? $version),
                'built_at' => $build['built_at'] ?? null,
                'label' => $safeLabel,
                'created_at' => now('UTC')->toIso8601String(),
                'panel_version' => (string) config('app.version', 'unknown'),
                'php_version' => PHP_VERSION,
                'database' => 'not included (code-only snapshot)',
                'git_commit' => $this->gitValue(['rev-parse', 'HEAD']) ?? ($build['git_commit'] ?? null),
                'git_tag' => $this->gitValue(['describe', '--tags', '--exact-match']) ?? ($build['git_tag'] ?? null),
                'source_archive' => basename($sourceZip),
                'source_sha256' => hash_file('sha256', $sourceZip),
                'database_dump' => null,
                'database_dump_sha256' => null,
                'database_dump_bytes' => 0,
                'database_backup_id' => null,
                'tables' => [],
                'counts_note' => 'Code-only snapshot created because the database backup failed. No database dump is included.',
                'migrations' => [],
            ];

            $this->writePrivateFile($tmp . '/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n", 'snapshot manifest');
            $this->writePrivateFile($tmp . '/README.txt', $this->readme($manifest), 'snapshot README');
            $this->writeChecksums($tmp);
            $verification = $this->verify($tmp);

            if (! $verification['ok']) {
                $failed = implode('; ', array_map(
                    fn (array $check): string => $check['name'] . ': ' . $check['detail'],
                    array_values(array_filter($verification['checks'], fn (array $check): bool => ! $check['ok']))
                ));
                throw new RuntimeException('Code-only snapshot self-verification failed: ' . $failed);
            }

            if (! File::moveDirectory($tmp, $path)) {
                throw new RuntimeException('Could not move code-only snapshot into its final directory.');
            }

            $this->restrictDirectory($path, 'snapshot directory');

            return ['path' => $path, 'manifest' => $manifest];
        } catch (\Throwable $exception) {
            if (File::exists($tmp) && ! File::deleteDirectory($tmp)) {
                Log::warning('Coin snapshot cleanup could not remove temporary directory.');
            }

            throw $exception instanceof RuntimeException ? $exception : new RuntimeException($exception->getMessage(), 0, $exception);
        }
    }

    /**
     * Restore only plugin source files from a snapshot into a plugin directory.
     * The panel root .env and all other environment files are never copied,
     * overwritten, or deleted.
     */
    public function restorePluginSource(string $snapshotPath, string $targetPluginPath): void
    {
        $source = rtrim($snapshotPath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'plugin';

        if (! is_dir($source) || ! is_file($source . '/plugin.json')) {
            throw new RuntimeException('Snapshot plugin source directory is missing or incomplete.');
        }

        $target = rtrim($targetPluginPath, DIRECTORY_SEPARATOR);
        if ($target === '' || $target === rtrim(base_path(), DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('Refusing to restore plugin source over the panel root.');
        }

        $skipped = 0;
        foreach (File::allFiles($source, true) as $file) {
            $relative = str_replace('\\', '/', $file->getRelativePathname());

            if (SnapshotFilePolicy::isExcluded($relative)) {
                $skipped++;
                continue;
            }

            if (SnapshotFilePolicy::containsSensitiveContent($file->getPathname())) {
                throw new RuntimeException('Sensitive material detected in snapshot source; refusing to restore it.');
            }
        }

        if ($skipped > 0) {
            Log::warning('Coin-System rollback skipped sensitive files from the snapshot.', ['count' => $skipped]);
        }

        if (File::isDirectory($target) && ! File::deleteDirectory($target)) {
            throw new RuntimeException('Could not clear the previous plugin directory for rollback.');
        }

        File::ensureDirectoryExists(dirname($target), 0755);
        File::ensureDirectoryExists($target, 0755);

        $this->copyDirectoryFiltered($source, $target, 0755, 0644);

        if (! is_file($target . '/plugin.json')) {
            throw new RuntimeException('Restored plugin manifest is missing.');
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

        if (File::isDirectory($path)) {
            $perms = @fileperms($path);
            $add('Snapshot directory is private', $perms !== false && ($perms & 0077) === 0);
        }

        $manifest = $this->readManifest($path);
        $add('Manifest is valid JSON', $manifest !== null);

        if ($manifest !== null) {
            $add('Plugin version matches manifest', $this->pluginVersionFrom($path . '/plugin/plugin.json') === (string) ($manifest['version'] ?? ''));
            $add('No environment file reference in manifest', ! array_key_exists('env_file', $manifest) || $manifest['env_file'] === null);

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

                $zipSensitive = $this->findSensitiveZipEntries($source);
                $add('Source archive contains no environment or secret files', $zipSensitive === [], implode(', ', array_slice($zipSensitive, 0, 5)));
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
        }

        $sensitiveFiles = $this->findSensitiveSnapshotFiles($path);
        $add('No environment or secret files included', $sensitiveFiles === [], implode(', ', array_slice($sensitiveFiles, 0, 5)));

        $nonPrivateFiles = [];
        if (File::isDirectory($path)) {
            foreach (File::allFiles($path, true) as $file) {
                $perms = @fileperms($file->getPathname());
                if ($perms === false || ($perms & 0077) !== 0) {
                    $nonPrivateFiles[] = str_replace('\\', '/', $file->getRelativePathname());
                }
            }
        }
        $add('Snapshot files are private', $nonPrivateFiles === [], implode(', ', array_slice($nonPrivateFiles, 0, 5)));

        $checksums = $this->verifyChecksums($path);
        $add('All checksums match', $checksums['ok'], $checksums['detail']);

        return ['ok' => ! in_array(false, array_column($checks, 'ok'), true), 'path' => $path, 'checks' => $checks];
    }

    public function root(): string
    {
        return storage_path('app/coin-system/snapshots');
    }

    protected function pluginPath(): string
    {
        return plugin_path('coin-system');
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

    protected function setPublicFile(string $path, string $label = 'restored plugin file'): void
    {
        BackupFileSecurity::setPublicFile($path, $label);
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
        return $this->pluginVersionFrom($this->pluginPath() . '/plugin.json');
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

        $this->ensurePrivateDirectory($destination, 'snapshot plugin directory');
        $this->copyDirectoryFiltered($source, $destination, 0700, 0600);
    }

    private function copyDirectoryFiltered(string $source, string $destination, int $directoryMode, int $fileMode): void
    {
        foreach (File::allFiles($source, true) as $file) {
            $relative = str_replace('\\', '/', $file->getRelativePathname());

            if (SnapshotFilePolicy::isExcluded($relative)) {
                continue;
            }

            if (SnapshotFilePolicy::containsSensitiveContent($file->getPathname())) {
                throw new RuntimeException('Sensitive material detected in snapshot source file: ' . $relative);
            }

            $target = $destination . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
            $parent = dirname($target);

            if ($directoryMode === 0700) {
                $this->ensurePrivateDirectory($parent, 'snapshot plugin directory');
            } else {
                File::ensureDirectoryExists($parent, $directoryMode);
            }

            if (! File::copy($file->getPathname(), $target)) {
                throw new RuntimeException('Could not copy plugin file into snapshot: ' . $relative);
            }

            if ($fileMode === 0600) {
                $this->restrictFile($target, 'snapshot source file');
            } else {
                $this->setPublicFile($target, 'restored plugin file');
            }
        }
    }

    private function zipDirectory(string $source, string $target): void
    {
        $temporaryTarget = dirname($target) . DIRECTORY_SEPARATOR . '.coin-source-' . bin2hex(random_bytes(8)) . '.tmp';

        try {
            $this->writePrivateFile($temporaryTarget, '', 'temporary source archive');
            $this->restrictFile($temporaryTarget, 'temporary source archive');

            $zip = new ZipArchive();
            if ($zip->open($temporaryTarget, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Could not create source archive.');
            }

            foreach (File::allFiles($source, true) as $file) {
                $relative = str_replace('\\', '/', $file->getRelativePathname());

                if (SnapshotFilePolicy::isExcluded($relative)) {
                    continue;
                }

                if (SnapshotFilePolicy::containsSensitiveContent($file->getPathname())) {
                    $zip->close();
                    throw new RuntimeException('Sensitive material detected in snapshot source file: ' . $relative);
                }

                $zip->addFile($file->getPathname(), 'coin-system/' . $relative);
            }

            if (! $zip->close()) {
                throw new RuntimeException('Could not finish source archive.');
            }

            $this->restrictFile($temporaryTarget, 'temporary source archive');

            if (File::exists($target)) {
                throw new RuntimeException('Snapshot source archive already exists.');
            }

            $this->movePrivateFile($temporaryTarget, $target, 'snapshot source archive');
            $this->restrictFile($target, 'snapshot source archive');
        } catch (\Throwable $exception) {
            if (File::exists($temporaryTarget)) {
                BackupFileSecurity::removeFile($temporaryTarget, 'temporary source archive');
            }
            if (File::exists($target)) {
                BackupFileSecurity::removeFile($target, 'incomplete snapshot source archive');
            }

            throw $exception;
        }
    }

    /** @return list<string> */
    private function findSensitiveSnapshotFiles(string $directory): array
    {
        $findings = [];

        if (! is_dir($directory)) {
            return $findings;
        }

        $allowedRootFiles = ['manifest.json', 'README.txt', 'CHECKSUMS.sha256', 'coin-tables.sql.gz'];

        foreach (File::allFiles($directory, true) as $file) {
            $relative = str_replace('\\', '/', $file->getRelativePathname());
            $path = $file->getPathname();

            if (str_starts_with($relative, 'plugin/')) {
                $pluginRelative = substr($relative, 7);
                if (SnapshotFilePolicy::isExcluded($pluginRelative) || SnapshotFilePolicy::containsSensitiveContent($path)) {
                    $findings[] = $relative;
                }
                continue;
            }

            if (in_array($relative, $allowedRootFiles, true)) {
                if (in_array($relative, ['manifest.json', 'README.txt', 'CHECKSUMS.sha256'], true) && SnapshotFilePolicy::containsSensitiveContent($path)) {
                    $findings[] = $relative;
                }
                continue;
            }

            if (preg_match('/^coin-system-src-v.+\.zip$/', $relative) === 1) {
                continue;
            }

            if (SnapshotFilePolicy::isExcluded($relative) || SnapshotFilePolicy::containsSensitiveContent($path)) {
                $findings[] = $relative;
            }
        }

        sort($findings);

        return $findings;
    }

    /** @return list<string> */
    private function findSensitiveZipEntries(string $zipPath): array
    {
        $findings = [];
        $zip = new ZipArchive();

        if ($zip->open($zipPath, ZipArchive::CHECKCONS) !== true) {
            return ['source archive could not be opened'];
        }

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            $relative = str_starts_with($name, 'coin-system/') ? substr($name, 12) : $name;

            if (SnapshotFilePolicy::isExcluded($relative)) {
                $findings[] = $name;
                continue;
            }

            $contents = $zip->getFromIndex($i);
            if (is_string($contents) && SnapshotFilePolicy::containsSensitiveText($contents)) {
                $findings[] = $name;
            }
        }

        $zip->close();
        sort($findings);

        return $findings;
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
        $migrationPath = $this->pluginPath() . '/database/migrations';
        if (! is_dir($migrationPath)) {
            return [];
        }

        $files = File::files($migrationPath);
        $names = array_map(fn ($file): string => $file->getBasename('.php'), $files);

        return DB::table('migrations')->whereIn('migration', $names)->orderBy('id')->pluck('migration')->all();
    }

    /** @return array<string, mixed>|null */
    private function buildInfo(): ?array
    {
        $path = $this->pluginPath() . '/BUILD-INFO.json';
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
        $this->writePrivateFile($directory . '/CHECKSUMS.sha256', implode("\n", $lines) . "\n", 'snapshot checksums');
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
        $dump = ! empty($manifest['database_dump'])
            ? (string) $manifest['database_dump']
            : (! empty($manifest['code_only'])
                ? 'none (code-only snapshot; database backup failed)'
                : 'none (no coin tables at snapshot time)');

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

Sensitive environment files, credentials, tokens and private keys are intentionally never copied into snapshots.

Verify:
  php artisan coin:snapshot:verify "{path}"

Restore code:
  1. Take a fresh coin backup.
  2. Uninstall or disable the plugin through the official Pelican plugin manager.
  3. Replace plugins/coin-system with plugin/ from this snapshot.
  4. Keep the panel's existing .env in place; snapshots never contain or restore environment secrets.
  5. chown -R www-data:www-data plugins/coin-system
  6. php artisan p:plugin:install coin-system
  7. php artisan optimize:clear && php artisan queue:restart
  8. php artisan coin:preflight && php artisan coin:selftest && php artisan coin:reconcile

Restore data (last resort only):
  - Take a fresh backup of the current coin tables first.
  - Restore only coin_* tables from coin-tables.sql.gz into the panel database.
  - Never restore over newer ledger data without an explicit decision.
  - Run coin:reconcile afterwards.

Do not overwrite this snapshot. Do not store it inside plugins/coin-system.
TXT;
    }
}
