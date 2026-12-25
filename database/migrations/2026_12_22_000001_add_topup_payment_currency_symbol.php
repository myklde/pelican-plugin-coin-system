<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('coin_topup_requests')) {
            return;
        }

        if (! Schema::hasColumn('coin_topup_requests', 'payment_currency_symbol')) {
            Schema::table('coin_topup_requests', function (Blueprint $table): void {
                $table->string('payment_currency_symbol', 32)->nullable();
            });
        }
    }

    public function down(): void
    {
        // Additive, data-preserving migration. Never drop the snapshot column automatically.
    }
};
