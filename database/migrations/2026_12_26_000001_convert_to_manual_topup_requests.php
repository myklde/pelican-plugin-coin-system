<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Convert top-up requests to the manual coin request model and remove all
     * stored payment credentials from existing installations.
     *
     * Existing balances, ledger entries, request history and statuses are kept.
     */
    public function up(): void
    {
        if (! Schema::hasTable('coin_topup_requests')) {
            return;
        }

        if (! Schema::hasColumn('coin_topup_requests', 'requested_coins_micros')) {
            Schema::table('coin_topup_requests', function (Blueprint $table): void {
                $table->unsignedBigInteger('requested_coins_micros')->nullable()->after('coins_micros');
            });
        }

        if (! Schema::hasColumn('coin_topup_requests', 'credited_coins_micros')) {
            Schema::table('coin_topup_requests', function (Blueprint $table): void {
                $table->unsignedBigInteger('credited_coins_micros')->nullable()->after('requested_coins_micros');
            });
        }

        DB::table('coin_topup_requests')
            ->whereNull('requested_coins_micros')
            ->update(['requested_coins_micros' => DB::raw('coins_micros')]);

        DB::table('coin_topup_requests')
            ->whereIn('status', ['approved', 'reversed'])
            ->whereNull('credited_coins_micros')
            ->update(['credited_coins_micros' => DB::raw('coins_micros')]);

        // Remove obsolete payment credential columns. Any remaining encrypted
        // values are removed together with the columns; history rows stay.
        $this->dropIndexIfExists('coin_topup_requests', 'uniq_coin_topup_paysafecard_hash');
        $this->dropIndexIfExists('coin_topup_requests', 'uniq_coin_topup_steam_hash');

        foreach ([
            'paysafecard_code',
            'paysafecard_code_hash',
            'paysafecard_code_deleted_at',
            'steam_code',
            'steam_code_hash',
            'steam_code_deleted_at',
            'payment_currency_symbol',
        ] as $column) {
            if (Schema::hasColumn('coin_topup_requests', $column)) {
                Schema::table('coin_topup_requests', function (Blueprint $table) use ($column): void {
                    $table->dropColumn($column);
                });
            }
        }

        if (Schema::hasTable('coin_settings')) {
            DB::table('coin_settings')->whereIn('key', [
                'topup.methods',
                'topup.instructions',
                'topup.min_eur_cents',
                'topup.max_eur_cents',
                'topup.rate_micros_per_eur_cent',
                'topup.quote_ttl_hours',
                'topup.currency_symbol',
            ])->delete();
        }
    }

    public function down(): void
    {
        // Data-preserving conversion. Removed payment credentials are never restored.
    }

    private function dropIndexIfExists(string $table, string $index): void
    {
        if (! Schema::hasIndex($table, $index)) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($index): void {
            $blueprint->dropUnique($index);
        });
    }
};
