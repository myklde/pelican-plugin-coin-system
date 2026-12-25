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
            'discord_message_id' => fn (Blueprint $table) => $table->string('discord_message_id', 32)->nullable(),
            'discord_message_channel_id' => fn (Blueprint $table) => $table->string('discord_message_channel_id', 32)->nullable(),
            'discord_message_status' => fn (Blueprint $table) => $table->string('discord_message_status', 16)->nullable(),
            'discord_message_attempts' => fn (Blueprint $table) => $table->unsignedTinyInteger('discord_message_attempts')->default(0),
            'discord_message_error' => fn (Blueprint $table) => $table->string('discord_message_error', 255)->nullable(),
            'discord_message_updated_at' => fn (Blueprint $table) => $table->timestamp('discord_message_updated_at')->nullable(),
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
        // No-op: Discord message references are audit/operations data and survive uninstall.
    }
};
