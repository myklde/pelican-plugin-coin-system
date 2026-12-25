<?php

namespace CoinSystem\Services\Compatibility;

use App\Models\Plugin;
use Composer\InstalledVersions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\ExecutableFinder;

class PreflightService
{
    /** @return array{ok:bool, profile:string, checks:array<int, array{id:string,status:string,message:string,details:array}>, summary:array{pass:int,warn:int,fail:int,not_configured:int}} */
    public function run(?string $profile = null): array
    {
        $profile ??= app()->environment('production') ? 'production' : 'development';
        $checks = [];

        $add = function (string $id, string $status, string $message, array $details = []) use (&$checks): void {
            $checks[] = compact('id', 'status', 'message', 'details');
        };

        $add('PF-01', PHP_VERSION_ID >= 80400 ? 'pass' : 'fail', 'PHP ' . PHP_VERSION);
        $add('PF-02', PHP_INT_SIZE === 8 ? 'pass' : 'fail', 'PHP integer size: ' . PHP_INT_SIZE);

        $extensions = ['pdo_mysql', 'intl', 'mbstring', 'zip', 'zlib', 'bcmath'];
        $missing = array_values(array_filter($extensions, fn (string $extension): bool => ! extension_loaded($extension)));
        $add('PF-03', $missing === [] ? 'pass' : 'fail', $missing === [] ? 'Required PHP extensions loaded.' : 'Missing PHP extensions: ' . implode(', ', $missing));

        foreach ([
            'PF-04' => ['laravel/framework', '13.'],
            'PF-05' => ['filament/filament', '5.'],
            'PF-06' => ['livewire/livewire', '4.'],
        ] as $id => [$package, $prefix]) {
            $version = InstalledVersions::isInstalled($package) ? InstalledVersions::getVersion($package) : null;
            $ok = is_string($version) && str_starts_with(ltrim($version, 'v'), $prefix);
            $add($id, $ok ? 'pass' : 'fail', ($version ? $package . ' ' . $version : $package . ' not installed.'));
        }

        $panelVersion = (string) config('app.version', 'unknown');
        $panelOk = $this->panelVersionSupported($panelVersion);
        $panelStatus = $panelVersion === 'canary' ? 'warn' : ($panelOk ? 'pass' : 'fail');
        $add('PF-07', $panelStatus, 'Pelican version: ' . $panelVersion . ($panelOk ? '' : ' (outside ^1.0.0-rc.4)'));

        $api = class_exists(Plugin::class) ? Plugin::SUPPORTED_API_VERSION : 0;
        $add('PF-08', $api >= 1 ? 'pass' : 'fail', 'Plugin API supported: ' . $api);

        $missingSchema = $this->missingCoreSchema();
        $add('PF-09', $missingSchema === [] ? 'pass' : 'fail', $missingSchema === [] ? 'Core schema present.' : 'Missing core schema: ' . implode(', ', $missingSchema));

        try {
            $driver = DB::getDriverName();
            $add('PF-10', in_array($driver, ['mysql', 'mariadb'], true) ? 'pass' : 'fail', 'Database driver: ' . $driver);
        } catch (\Throwable $exception) {
            $add('PF-10', 'fail', 'Database unavailable: ' . $exception->getMessage());
        }

        try {
            $store = Cache::store();
            $add('PF-11', method_exists($store, 'getStore') && $store->getStore() instanceof \Illuminate\Contracts\Cache\LockProvider ? 'pass' : 'fail', 'Cache store: ' . config('cache.default'));
        } catch (\Throwable $exception) {
            $add('PF-11', 'fail', 'Cache unavailable: ' . $exception->getMessage());
        }

        $heartbeat = Cache::get('health:checks:schedule:latestHeartbeatAt');
        if (! $heartbeat) {
            $add('PF-12', 'warn', 'Scheduler heartbeat missing.');
        } else {
            $age = now()->timestamp - (int) $heartbeat;
            $add('PF-12', $age <= 300 ? 'pass' : 'fail', 'Scheduler heartbeat age: ' . $age . 's');
        }

        $storagePaths = [
            storage_path('app'),
            storage_path('framework/cache'),
            base_path('bootstrap/cache'),
        ];
        $storageWritable = collect($storagePaths)->every(fn (string $path): bool => is_dir($path) && is_writable($path));
        $add('PF-13', $storageWritable ? 'pass' : 'fail', 'Storage/cache writable: ' . ($storageWritable ? 'yes' : 'no'));

        $free = @disk_free_space(base_path());
        $freeMb = $free === false ? 0 : (int) floor($free / 1024 / 1024);
        $add('PF-14', $freeMb >= 100 ? 'pass' : 'fail', 'Free disk: ' . $freeMb . ' MB');

        $dump = (new ExecutableFinder())->find('mariadb-dump') ?? (new ExecutableFinder())->find('mysqldump');
        $add('PF-W1', $dump ? 'pass' : 'warn', $dump ? 'Dump binary: ' . $dump : 'No dump binary found.');

        $queue = (string) config('queue.default');
        $add('PF-W2', $queue !== 'sync' ? 'pass' : 'warn', 'Queue connection: ' . $queue);

        $cache = (string) config('cache.default');
        $add('PF-W3', $cache !== 'file' ? 'pass' : 'warn', 'Cache store: ' . $cache . ($cache === 'file' ? ' (single-host locks)' : ''));

        if (Schema::hasTable('servers')) {
            $zero = DB::table('servers')->where('memory', 0)->orWhere('disk', 0)->orWhere('cpu', 0)->count();
            $add('PF-W4', $zero === 0 ? 'pass' : 'warn', 'Servers with zero/unlimited resources: ' . $zero);
        }

        $hooks = [
            'TOPBAR_END' => defined(\Filament\View\PanelsRenderHook::class . '::TOPBAR_END'),
            'USER_MENU_BEFORE' => defined(\Filament\View\PanelsRenderHook::class . '::USER_MENU_BEFORE'),
            'PAGE_START' => defined(\Filament\View\PanelsRenderHook::class . '::PAGE_START'),
        ];
        $add('PF-W5', in_array(false, $hooks, true) ? 'warn' : 'pass', 'UI hooks: ' . implode(', ', array_keys(array_filter($hooks))));

        if (class_exists(Plugin::class)) {
            try {
                $plugins = Plugin::query()->pluck('id')->all();
                $add('PF-W6', 'pass', 'Installed plugins: ' . (implode(', ', $plugins) ?: 'none'));
            } catch (\Throwable $exception) {
                $add('PF-W6', 'warn', 'Could not read plugin list: ' . $exception->getMessage());
            }
        }

        $add('PF-W7', app()->isDownForMaintenance() ? 'warn' : 'pass', 'Panel maintenance: ' . (app()->isDownForMaintenance() ? 'yes' : 'no'));

        if ($profile === 'production') {
            $probeHost = trim((string) config('coin-system.preflight.production_probe_host', ''));
            $probePort = max(1, min(65535, (int) config('coin-system.preflight.production_probe_port', 443)));
            $probeTimeout = max(1, (int) config('coin-system.preflight.production_probe_timeout', 2));

            if ($probeHost === '') {
                $add('PF-16', 'not_configured', 'Production probe host is not configured; production reachability was not tested.');
            } elseif ($this->productionReachable($probeHost, $probePort, $probeTimeout)) {
                $add('PF-16', 'pass', 'Configured production probe host is reachable.');
            } else {
                $add('PF-16', 'fail', 'Configured production probe host is unreachable.');
            }
        }

        $summary = ['pass' => 0, 'warn' => 0, 'fail' => 0, 'not_configured' => 0];
        foreach ($checks as $check) {
            $summary[$check['status']]++;
        }

        return [
            'ok' => $summary['fail'] === 0 && $summary['not_configured'] === 0,
            'profile' => $profile,
            'checks' => $checks,
            'summary' => $summary,
        ];
    }

    private function panelVersionSupported(string $version): bool
    {
        if ($version === 'canary') {
            return true;
        }

        return version_compare($version, '1.0.0-rc.4', '>=') && version_compare($version, '2.0.0', '<');
    }

    /** @return string[] */
    private function missingCoreSchema(): array
    {
        $missing = [];

        $tables = ['users', 'servers', 'nodes', 'notifications'];
        foreach ($tables as $table) {
            if (! Schema::hasTable($table)) {
                $missing[] = $table;
            }
        }

        if (Schema::hasTable('users') && ! Schema::hasColumn('users', 'id')) {
            $missing[] = 'users.id';
        }

        $serverColumns = ['id', 'uuid', 'owner_id', 'node_id', 'memory', 'disk', 'cpu', 'status'];
        foreach ($serverColumns as $column) {
            if (Schema::hasTable('servers') && ! Schema::hasColumn('servers', $column)) {
                $missing[] = 'servers.' . $column;
            }
        }

        return $missing;
    }

    protected function productionReachable(string $host, int $port, int $timeout): bool
    {
        $socket = @fsockopen($host, $port, $errno, $errstr, $timeout);

        if ($socket === false) {
            return false;
        }

        fclose($socket);

        return true;
    }
}
