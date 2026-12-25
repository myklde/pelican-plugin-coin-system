<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Remove the resource-management feature that is now handled by another plugin.
     *
     * A full pre-removal snapshot was created before this migration. Only tables
     * and settings created solely for Server Management / Resource Manager /
     * Live Monitoring / Resource Protection / user allocation are removed.
     * Wallet, ledger, billing, top-up, tariff and notification data are untouched.
     */
    public function up(): void
    {
        foreach ([
            'coin_resource_events',
            'coin_server_reservations',
            'coin_user_resource_limits',
            'coin_resource_capacity',
        ] as $table) {
            if (Schema::hasTable($table)) {
                Schema::drop($table);
            }
        }

        if (Schema::hasTable('coin_settings')) {
            DB::table('coin_settings')
                ->where(function ($query): void {
                    $query->where('key', 'like', 'resource.%')
                        ->orWhere('key', 'like', 'user_allocations.%')
                        ->orWhereIn('key', [
                            'modules.resource_manager',
                            'modules.live_monitoring',
                            'modules.resource_protection',
                            'modules.notification_center',
                        ]);
                })
                ->delete();
        }

        if (Schema::hasTable('migrations')) {
            DB::table('migrations')
                ->where('migration', '2026_12_17_000001_add_resource_manager')
                ->delete();
        }
    }

    public function down(): void
    {
        // Removed feature. Uninstall and rollback never recreate resource tables.
    }
};
