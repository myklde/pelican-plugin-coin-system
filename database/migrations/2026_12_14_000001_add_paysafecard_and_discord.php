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
            'paysafecard_code' => fn (Blueprint $table) => $table->text('paysafecard_code')->nullable(),
            'paysafecard_code_hash' => fn (Blueprint $table) => $table->char('paysafecard_code_hash', 64)->nullable(),
            'paysafecard_code_deleted_at' => fn (Blueprint $table) => $table->timestamp('paysafecard_code_deleted_at')->nullable(),
            'discord_notified_at' => fn (Blueprint $table) => $table->timestamp('discord_notified_at')->nullable(),
            'discord_notification_attempts' => fn (Blueprint $table) => $table->unsignedTinyInteger('discord_notification_attempts')->default(0),
            'discord_notification_error' => fn (Blueprint $table) => $table->string('discord_notification_error', 255)->nullable(),
        ];

        foreach ($columns as $name => $definition) {
            if (! Schema::hasColumn('coin_topup_requests', $name)) {
                Schema::table('coin_topup_requests', function (Blueprint $table) use ($definition): void {
                    $definition($table);
                });
            }
        }

        if (! Schema::hasIndex('coin_topup_requests', 'uniq_coin_topup_paysafecard_hash')) {
            Schema::table('coin_topup_requests', function (Blueprint $table): void {
                $table->unique('paysafecard_code_hash', 'uniq_coin_topup_paysafecard_hash');
            });
        }
    }

    public function down(): void
    {
        // No-op: sensitive top-up metadata and duplicate-prevention hashes must survive uninstall.
    }
};
