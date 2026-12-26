<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Migrate existing non-root roles from the old broad wallet permission to
     * least-privilege read permissions and preserve explicitly granted wallet
     * actions. It never grants write, approval or settings permissions based on
     * the former "viewList coinWallet" permission.
     */
    public function up(): void
    {
        if (! Schema::hasTable('roles') || ! Schema::hasTable('permissions') || ! Schema::hasTable('role_has_permissions')) {
            return;
        }

        $permissionTable = DB::getSchemaBuilder()->hasColumn('permissions', 'created_at') ? true : false;

        $permissionNames = [
            'viewList coinWallet',
            'view coinWallet',
            'credit coinWallet',
            'debit coinWallet',
            'freeze coinWallet',
            'toggleTransfers coinWallet',
            'grantBonus coinWallet',
            'excludeFromBilling coinWallet',
            'viewList coinLedgerTransaction',
            'view coinLedgerTransaction',
            'create coinTopupRequest',
            'viewOwn coinTopupRequest',
            'viewList coinTopupRequest',
            'view coinTopupRequest',
            'approve coinTopupRequest',
            'reject coinTopupRequest',
            'reverse coinTopupRequest',
            'view coinDashboard',
            'view coinStatistics',
            'view coinPricing',
            'update coinPricing',
            'view coinSettings',
            'updateGeneral coinSettings',
            'updateBilling coinSettings',
            'view coinDiscord',
            'update coinDiscord',
            'view coinHealth',
            'operate coinHealth',
        ];

        foreach ($permissionNames as $permissionName) {
            if (DB::table('permissions')->where('name', $permissionName)->where('guard_name', 'web')->exists()) {
                continue;
            }

            $row = [
                'name' => $permissionName,
                'guard_name' => 'web',
            ];

            if ($permissionTable) {
                $row['created_at'] = now('UTC');
                $row['updated_at'] = now('UTC');
            }

            DB::table('permissions')->insert($row);
        }

        $roles = DB::table('roles')->get();

        foreach ($roles as $role) {
            if ((string) $role->name === 'Root Admin') {
                continue;
            }

            $rolePermissions = DB::table('role_has_permissions')
                ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
                ->where('role_has_permissions.role_id', $role->id)
                ->pluck('permissions.name')
                ->all();

            $grant = [];

            if (in_array('viewList coinWallet', $rolePermissions, true)) {
                $grant = array_merge($grant, [
                    'viewList coinWallet',
                    'view coinWallet',
                    'viewList coinLedgerTransaction',
                    'view coinLedgerTransaction',
                    'viewList coinTopupRequest',
                    'view coinTopupRequest',
                    'view coinDashboard',
                    'view coinStatistics',
                    'view coinPricing',
                    'view coinSettings',
                    'view coinDiscord',
                    'view coinHealth',
                ]);
            }

            if (in_array('viewList coinLedgerTransaction', $rolePermissions, true)) {
                $grant = array_merge($grant, ['viewList coinLedgerTransaction', 'view coinLedgerTransaction']);
            }

            if (in_array('adjust coinWallet', $rolePermissions, true)) {
                $grant = array_merge($grant, ['credit coinWallet', 'debit coinWallet']);
            }

            if (in_array('freeze coinWallet', $rolePermissions, true)) {
                $grant[] = 'freeze coinWallet';
            }

            if (in_array('toggleTransfers coinWallet', $rolePermissions, true)) {
                $grant[] = 'toggleTransfers coinWallet';
            }

            $grant = array_values(array_unique($grant));

            foreach ($grant as $permissionName) {
                $permissionId = DB::table('permissions')
                    ->where('name', $permissionName)
                    ->where('guard_name', (string) $role->guard_name)
                    ->value('id');

                if ($permissionId === null) {
                    $row = [
                        'name' => $permissionName,
                        'guard_name' => (string) $role->guard_name,
                    ];

                    if ($permissionTable) {
                        $row['created_at'] = now('UTC');
                        $row['updated_at'] = now('UTC');
                    }

                    $permissionId = DB::table('permissions')->insertGetId($row);
                }

                $exists = DB::table('role_has_permissions')
                    ->where('role_id', $role->id)
                    ->where('permission_id', $permissionId)
                    ->exists();

                if (! $exists) {
                    DB::table('role_has_permissions')->insert([
                        'role_id' => $role->id,
                        'permission_id' => $permissionId,
                    ]);
                }
            }

            // The old combined adjustment permission is replaced by separate
            // credit and debit permissions.
            $legacyAdjustId = DB::table('permissions')->where('name', 'adjust coinWallet')->value('id');

            if ($legacyAdjustId !== null) {
                DB::table('role_has_permissions')
                    ->where('role_id', $role->id)
                    ->where('permission_id', $legacyAdjustId)
                    ->delete();
            }
        }

        try {
            if (class_exists(\Spatie\Permission\PermissionRegistrar::class)) {
                app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
            }
        } catch (\Throwable) {
            // Cache clearing is best effort; the panel clears caches after updates.
        }
    }

    public function down(): void
    {
        // Permission migration is forward-only; removed broad permissions are not restored.
    }
};
