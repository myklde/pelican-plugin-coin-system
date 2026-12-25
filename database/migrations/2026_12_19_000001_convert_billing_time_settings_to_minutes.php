<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Convert the legacy hour/day billing settings to minutes.
     *
     * Existing hour/day keys are intentionally kept for rollback compatibility.
     * The new keys are authoritative and are only created when missing, so
     * running this migration again cannot convert a value twice.
     */
    public function up(): void
    {
        if (! Schema::hasTable('coin_settings')) {
            return;
        }

        $migrations = [
            'billing.grace_hours' => ['billing.grace_minutes', 60],
            'billing.auto_delete_days' => ['billing.auto_delete_minutes', 1440],
            'billing.warning_hours' => ['billing.warning_minutes', 60],
            'billing.pre_suspend_hours' => ['billing.pre_suspend_minutes', 60],
            'billing.auto_unlock_min_hours' => ['billing.auto_unlock_minutes', 60],
        ];

        foreach ($migrations as $oldKey => [$newKey, $factor]) {
            $old = DB::table('coin_settings')->where('key', $oldKey)->first();

            if (! $old) {
                continue;
            }

            if (DB::table('coin_settings')->where('key', $newKey)->exists()) {
                continue;
            }

            DB::table('coin_settings')->insert([
                'key' => $newKey,
                'value' => max(0, (int) $old->value) * $factor,
                'type' => 'int',
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);
        }
    }

    public function down(): void
    {
        // Non-destructive settings conversion. Old keys remain available for rollback.
    }
};
