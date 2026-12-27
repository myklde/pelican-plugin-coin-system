<?php

namespace CoinSystem\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Clears only the compiled Blade files that belong to Coin-System.
 *
 * Plugin archives preserve source file timestamps, so a stale compiled view
 * from an older plugin version can be newer than the freshly extracted view
 * and survive Laravel's timestamp-based expiration check. Clearing the
 * plugin's own compiled paths during install/update and when the plugin build
 * fingerprint changes prevents old templates from being reused.
 */
final class CompiledViews
{
    public const FINGERPRINT_CACHE_KEY = 'coin-system.compiled-views.fingerprint';

    /**
     * Delete compiled Blade files for every Coin-System view.
     */
    public static function clear(): int
    {
        try {
            $compiler = app('blade.compiler');

            if (! is_object($compiler) || ! method_exists($compiler, 'getCompiledPath')) {
                return 0;
            }

            $deleted = 0;

            foreach (self::viewDirectories() as $directory) {
                if (! File::isDirectory($directory)) {
                    continue;
                }

                foreach (File::allFiles($directory) as $file) {
                    if (! str_ends_with($file->getFilename(), '.blade.php')) {
                        continue;
                    }

                    $source = realpath($file->getPathname()) ?: $file->getPathname();
                    $compiled = $compiler->getCompiledPath($source);

                    if (is_string($compiled) && File::exists($compiled) && File::delete($compiled)) {
                        $deleted++;
                    }
                }
            }

            if ($deleted > 0) {
                self::forgetEngineCache();
            }

            return $deleted;
        } catch (Throwable $exception) {
            report($exception);

            return 0;
        }
    }

    /**
     * Always clear the plugin's compiled views and remember the current build.
     */
    public static function refresh(): int
    {
        $deleted = self::clear();
        self::rememberFingerprint();

        return $deleted;
    }

    /**
     * Clear the plugin's compiled views once per plugin build fingerprint.
     */
    public static function ensureFresh(): int
    {
        $fingerprint = self::fingerprint();
        $cached = null;
        $cacheAvailable = false;

        try {
            $cached = Cache::get(self::FINGERPRINT_CACHE_KEY);
            $cacheAvailable = true;
        } catch (Throwable) {
            // If the cache store is unavailable, still invalidate stale views below.
        }

        if ($cacheAvailable && $cached === $fingerprint) {
            return 0;
        }

        $deleted = self::clear();
        self::rememberFingerprint();

        return $deleted;
    }

    public static function fingerprint(): string
    {
        $manifest = self::readJson(self::pluginPath('plugin.json'));
        $build = self::readJson(self::pluginPath('BUILD-INFO.json'));

        $data = [
            'version' => $manifest['version'] ?? null,
            'commit' => $build['git_commit'] ?? null,
            'built_at' => $build['built_at'] ?? null,
        ];

        return hash('sha256', (string) json_encode($data, JSON_UNESCAPED_SLASHES));
    }

    /** @return array<string, mixed> */
    private static function readJson(string $path): array
    {
        if (! is_file($path)) {
            return [];
        }

        try {
            $decoded = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

            return is_array($decoded) ? $decoded : [];
        } catch (Throwable) {
            return [];
        }
    }

    private static function rememberFingerprint(): void
    {
        try {
            Cache::forever(self::FINGERPRINT_CACHE_KEY, self::fingerprint());
        } catch (Throwable) {
            // View files are already cleared; a missing marker only causes one extra refresh.
        }
    }

    /** @return array<int, string> */
    private static function viewDirectories(): array
    {
        $directories = [];

        try {
            if (app()->bound('view')) {
                $hints = app('view')->getFinder()->getHints();

                foreach ($hints['coin-system'] ?? [] as $directory) {
                    if (is_string($directory) && $directory !== '') {
                        $directories[] = $directory;
                    }
                }
            }
        } catch (Throwable) {
            // Fall back to the plugin path below.
        }

        $fallback = self::pluginPath('resources/views');
        if ($fallback !== '') {
            $directories[] = $fallback;
        }

        $resolved = [];

        foreach ($directories as $directory) {
            $real = realpath($directory) ?: $directory;

            if (is_dir($real)) {
                $resolved[$real] = true;
            }
        }

        return array_keys($resolved);
    }

    private static function pluginPath(string $relative = ''): string
    {
        if (function_exists('plugin_path')) {
            return $relative === '' ? plugin_path('coin-system') : plugin_path('coin-system', $relative);
        }

        $base = dirname(__DIR__, 2);

        return $relative === '' ? $base : $base . '/' . ltrim($relative, '/');
    }

    private static function forgetEngineCache(): void
    {
        try {
            $engine = app('view.engine.resolver')->resolve('blade');

            if (is_object($engine) && method_exists($engine, 'forgetCompiledOrNotExpired')) {
                $engine->forgetCompiledOrNotExpired();
            }
        } catch (Throwable) {
            // Best effort: deleting the compiled file is sufficient for new requests.
        }
    }
}
