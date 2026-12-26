<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Billing is opt-in. Existing installations upgrading from 2.2.5 must not
     * begin charging or suspending servers until an administrator enables it.
     */
    public function up(): void
    {
        if (! Schema::hasTable('coin_settings')) {
            return;
        }

        $now = now('UTC');
        $existing = DB::table('coin_settings')->where('key', 'billing.enabled')->first();

        if ($existing) {
            DB::table('coin_settings')->where('key', 'billing.enabled')->update([
                'value' => json_encode(false),
                'type' => 'bool',
                'updated_at' => $now,
            ]);
        } else {
            DB::table('coin_settings')->insert([
                'key' => 'billing.enabled',
                'value' => json_encode(false),
                'type' => 'bool',
                'updated_by' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        // Billing default safety setting. Setting migration records reset on uninstall.
    }
};
