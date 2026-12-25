<?php

namespace CoinSystem\Providers;

use App\Enums\ConsoleWidgetPosition;
use App\Filament\Server\Pages\Console;
use App\Jobs\Plugin\InstallPlugin;
use App\Jobs\Plugin\UninstallPlugin;
use App\Jobs\Plugin\UpdatePlugin;
use App\Models\Role;
use App\Models\Server;
use App\Models\User;
use CoinSystem\Filament\Server\Widgets\ServerCoinWidget;
use CoinSystem\Models\BillingState;
use CoinSystem\Models\DeletedServer;
use CoinSystem\Models\LedgerTransaction;
use CoinSystem\Models\Wallet;
use CoinSystem\Services\Backup\DatabaseBackupService;
use CoinSystem\Services\Billing\BillingStateService;
use CoinSystem\Services\Notifications\NotificationService;
use CoinSystem\Policies\LedgerTransactionPolicy;
use CoinSystem\Policies\WalletPolicy;
use CoinSystem\Services\Signup\SignupGrantService;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class CoinSystemServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(plugin_path('coin-system', 'config/coin-system.php'), 'coin-system');

        try {
            if (class_exists(Role::class)) {
                Role::registerCustomDefaultPermissions('coinWallet');
                Role::registerCustomDefaultPermissions('coinLedgerTransaction');
                Role::registerCustomPermissions([
                    'coinWallet' => ['adjust', 'freeze', 'toggleTransfers'],
                ]);
            }
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    public function boot(): void
    {
        // A broken plugin must never take the panel down. Provider boot must not query the DB.
        try {
            $this->loadViewsFrom(plugin_path('coin-system', 'resources/views'), 'coin-system');
            $this->loadTranslationsFrom(plugin_path('coin-system', 'lang'), 'coin-system');

            if (is_dir(plugin_path('coin-system', 'database/migrations'))) {
                $this->loadMigrationsFrom(plugin_path('coin-system', 'database/migrations'));
            }

            Gate::policy(Wallet::class, WalletPolicy::class);
            Gate::policy(LedgerTransaction::class, LedgerTransactionPolicy::class);

            User::created(function (User $user): void {
                try {
                    app(SignupGrantService::class)->handleUserCreated($user);
                } catch (\Throwable $exception) {
                    report($exception);
                }
            });

            Server::deleting(function (Server $server): void {
                try {
                    $state = BillingState::query()->where('server_id', $server->id)->first();

                    if ($state) {
                        DeletedServer::query()->firstOrCreate(
                            ['server_id' => (int) $server->id],
                            [
                                'server_uuid' => $server->uuid,
                                'owner_id' => (int) $server->owner_id,
                                'node_id' => (int) $server->node_id,
                                'reason' => 'core',
                                'deleted_at' => now('UTC'),
                            ]
                        );

                        app(BillingStateService::class)->markDeleted($state);
                    }
                } catch (\Throwable $exception) {
                    report($exception);
                }
            });

            if (class_exists(Console::class) && enum_exists(ConsoleWidgetPosition::class)) {
                Console::registerCustomWidgets(ConsoleWidgetPosition::AboveConsole, [ServerCoinWidget::class]);
            }

            $this->registerPluginLifecycleBackup();

            // The official updater replaces files in the running process; classes may be stale.
            // Sync the recorded version after boot so the next request/command reflects the manifest.
            $this->app->booted(function (): void {
                try {
                    $manifest = plugin_path('coin-system', 'plugin.json');

                    if (! is_file($manifest)) {
                        return;
                    }

                    $version = (string) (json_decode((string) file_get_contents($manifest), true, 512, JSON_THROW_ON_ERROR)['version'] ?? '');

                    if ($version === '') {
                        return;
                    }

                    $current = DB::table('coin_plugin_state')->where('id', 1)->value('plugin_version');

                    if ($current !== null && $current !== $version) {
                        DB::table('coin_plugin_state')->where('id', 1)->update(['plugin_version' => $version, 'updated_at' => now('UTC')]);
                    }
                } catch (\Throwable) {
                    // Never break the panel because of a version display sync.
                }
            });

            if ($this->app->runningInConsole()) {
                Schedule::command('coin:sample:enqueue')->everyMinute()->withoutOverlapping(5);
                Schedule::command('coin:bill')->everyMinute()->withoutOverlapping(5);
                Schedule::command('coin:bonus:expire')->everyMinute()->withoutOverlapping(5);
                Schedule::command('coin:warn')->everyFifteenMinutes()->withoutOverlapping(5);
                Schedule::command('coin:enforce')->everyMinute()->withoutOverlapping(5);
                Schedule::command('coin:suspension:reconcile')->everyTenMinutes()->withoutOverlapping(5);
                Schedule::command('coin:prune')->daily();
                Schedule::command('coin:rollup')->daily();
            }
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    private function registerPluginLifecycleBackup(): void
    {
        Event::listen(JobProcessing::class, function (JobProcessing $event): void {
            $name = $event->job->resolveName();

            if (! in_array($name, [UpdatePlugin::class, InstallPlugin::class, UninstallPlugin::class], true)) {
                return;
            }

            $pluginId = null;

            try {
                $payload = $event->job->payload();
                $command = unserialize($payload['data']['command'] ?? '');
                $pluginId = $command->pluginId ?? null;
            } catch (\Throwable) {
                // If the payload cannot be inspected, back up conservatively.
            }

            if ($pluginId !== null && $pluginId !== 'coin-system') {
                return;
            }

            try {
                app(DatabaseBackupService::class)->backup('job:' . $name);
            } catch (\Throwable $exception) {
                try {
                    app(NotificationService::class)->toAdmins(
                        'update_backup_failed',
                        'Coin update aborted',
                        'Backup failed before ' . class_basename($name) . ': ' . $exception->getMessage(),
                        'update_backup_failed:' . now('UTC')->timestamp
                    );
                } catch (\Throwable) {
                }

                throw $exception;
            }
        });

        Event::listen(CommandStarting::class, function (CommandStarting $event): void {
            if (! in_array($event->command, ['p:plugin:update', 'p:plugin:uninstall', 'p:plugin:install'], true)) {
                return;
            }

            $id = null;

            try {
                $id = $event->input->getArgument('id');
            } catch (\Throwable) {
            }

            if ($id !== null && $id !== 'coin-system') {
                return;
            }

            if (! \Illuminate\Support\Facades\Schema::hasTable('coin_plugin_state')) {
                return;
            }

            try {
                app(DatabaseBackupService::class)->backup('command:' . $event->command);
            } catch (\Throwable $exception) {
                try {
                    app(NotificationService::class)->toAdmins(
                        'update_backup_failed',
                        'Coin update aborted',
                        'Backup failed before ' . $event->command . ': ' . $exception->getMessage(),
                        'update_backup_failed:' . now('UTC')->timestamp
                    );
                } catch (\Throwable) {
                }

                throw $exception;
            }
        });
    }
}
