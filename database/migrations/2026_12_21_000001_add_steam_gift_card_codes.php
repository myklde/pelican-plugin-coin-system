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

        $columns = [
            'steam_code' => fn (Blueprint $table) => $table->text('steam_code')->nullable(),
            'steam_code_hash' => fn (Blueprint $table) => $table->char('steam_code_hash', 64)->nullable(),
            'steam_code_deleted_at' => fn (Blueprint $table) => $table->timestamp('steam_code_deleted_at')->nullable(),
        ];

        foreach ($columns as $name => $definition) {
            if (! Schema::hasColumn('coin_topup_requests', $name)) {
                Schema::table('coin_topup_requests', function (Blueprint $table) use ($definition): void {
                    $definition($table);
                });
            }
        }

        if (! Schema::hasIndex('coin_topup_requests', 'uniq_coin_topup_steam_hash')) {
            Schema::table('coin_topup_requests', function (Blueprint $table): void {
                $table->unique('steam_code_hash', 'uniq_coin_topup_steam_hash');
            });
        }
    }

    public function down(): void
    {
        // No-op: sensitive top-up metadata and duplicate-prevention hashes must survive uninstall.
    }
};
