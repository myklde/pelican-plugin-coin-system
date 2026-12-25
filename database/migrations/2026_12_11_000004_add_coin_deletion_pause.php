<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('coin_billing_state') && ! Schema::hasColumn('coin_billing_state', 'deletion_paused_at')) {
            Schema::table('coin_billing_state', function (Blueprint $table) {
                $table->timestamp('deletion_paused_at')->nullable()->after('delete_pending_since');
            });
        }
    }

    public function down(): void
    {
        // No-op: deletion pause is part of the data model and must survive uninstall.
    }
};
