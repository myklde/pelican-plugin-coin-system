<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('coin_billing_charges')
            && ! Schema::hasIndex('coin_billing_charges', 'idx_coin_billing_charges_ledger_tx')) {
            Schema::table('coin_billing_charges', function (Blueprint $table): void {
                $table->index('ledger_tx_id', 'idx_coin_billing_charges_ledger_tx');
            });
        }
    }

    public function down(): void
    {
        // No-op: the index is part of the data model and survives uninstall.
    }
};
