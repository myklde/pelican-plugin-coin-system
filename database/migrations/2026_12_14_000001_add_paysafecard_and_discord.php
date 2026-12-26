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

    }

    public function down(): void
    {
        // No-op: operational top-up metadata survives uninstall.
    }
};
