<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add pico-coin price columns (1e-12 coin) so tariff prices can keep up
     * to 10 decimal places. Existing micro-coin columns stay in place for
     * backward compatibility and historical rows.
     */
    public function up(): void
    {
        foreach (['coin_tariffs', 'coin_tariff_prices', 'coin_billing_charges'] as $table) {
            $this->addPicoColumns($table);
            $this->backfillFromMicros($table);
        }

        if (
            Schema::hasTable('coin_billing_state')
            && Schema::hasColumn('coin_billing_state', 'rounding_residual_micros')
            && DB::getDriverName() !== 'sqlite'
        ) {
            Schema::table('coin_billing_state', function (Blueprint $table): void {
                $table->decimal('rounding_residual_micros', 40, 24)->default(0)->change();
            });
        }
    }

    public function down(): void
    {
        // Never drop price precision or history on uninstall. Deletion is an explicit coin:purge operation.
    }

    private function addPicoColumns(string $table): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }

        foreach (['memory', 'cpu', 'disk'] as $component) {
            $column = $component . '_price_pico';

            if (! Schema::hasColumn($table, $column)) {
                Schema::table($table, function (Blueprint $blueprint) use ($column): void {
                    $blueprint->unsignedBigInteger($column)->default(0);
                });
            }
        }
    }

    private function backfillFromMicros(string $table): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }

        foreach (['memory', 'cpu', 'disk'] as $component) {
            $pico = $component . '_price_pico';
            $micros = $component . '_price_micros';

            if (! Schema::hasColumn($table, $pico) || ! Schema::hasColumn($table, $micros)) {
                continue;
            }

            DB::table($table)
                ->where($pico, 0)
                ->where($micros, '>', 0)
                ->update([$pico => DB::raw($micros . ' * 1000000')]);
        }
    }
};
