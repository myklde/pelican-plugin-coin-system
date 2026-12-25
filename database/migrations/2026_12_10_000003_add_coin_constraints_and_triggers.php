<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $checks = [
            'coin_wallets' => [
                'chk_coin_wallets_regular_nonnegative' => 'regular_micros >= 0',
                'chk_coin_wallets_bonus_nonnegative' => 'bonus_micros >= 0',
            ],
            'coin_bonus_grants' => [
                'chk_coin_bonus_remaining_nonnegative' => 'remaining_micros >= 0',
                'chk_coin_bonus_remaining_lte_amount' => 'remaining_micros <= amount_micros',
            ],
            'coin_claims' => [
                'chk_coin_claims_remaining_nonnegative' => 'remaining_micros >= 0',
                'chk_coin_claims_remaining_lte_amount' => 'remaining_micros <= amount_micros',
            ],
        ];

        $database = DB::getDatabaseName();

        foreach ($checks as $table => $constraints) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $existing = collect(DB::select(
                'SELECT constraint_name FROM information_schema.table_constraints '
                . 'WHERE constraint_schema = ? AND table_name = ? AND constraint_type = ?',
                [$database, $table, 'CHECK']
            ))->pluck('constraint_name')->all();

            foreach ($constraints as $name => $expression) {
                if (in_array($name, $existing, true)) {
                    continue;
                }

                try {
                    DB::statement("ALTER TABLE `{$table}` ADD CONSTRAINT `{$name}` CHECK ({$expression})");
                } catch (\Throwable $exception) {
                    report($exception);
                }
            }
        }

        $triggers = [
            'coin_ledger_tx' => 'coin_ledger_tx is append-only',
            'coin_ledger_entries' => 'coin_ledger_entries is append-only',
            'coin_audit_log' => 'coin_audit_log is append-only',
        ];

        foreach ($triggers as $table => $message) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            foreach (['UPDATE', 'DELETE'] as $operation) {
                $name = 'trg_' . $table . '_no_' . strtolower($operation);

                $exists = DB::selectOne(
                    'SELECT 1 AS present FROM information_schema.triggers '
                    . 'WHERE trigger_schema = ? AND trigger_name = ? LIMIT 1',
                    [$database, $name]
                );

                if ($exists !== null) {
                    continue;
                }

                try {
                    DB::unprepared("CREATE TRIGGER `{$name}` BEFORE {$operation} ON `{$table}` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$message}'");
                } catch (\Throwable $exception) {
                    report($exception);
                }
            }
        }
    }

    public function down(): void
    {
        // No-op: append-only constraints are part of the data model.
    }
};
