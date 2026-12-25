<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('coin_plugin_state')) {
            Schema::create('coin_plugin_state', function (Blueprint $table) {
                $table->unsignedTinyInteger('id')->primary();
                $table->string('plugin_version', 32)->default('0.1.0');
                $table->timestamp('installed_at')->nullable();
                $table->timestamp('last_billing_run_at')->nullable();
                $table->timestamp('last_billing_ok_at')->nullable();
                $table->timestamp('last_backup_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        // Never drop coin data on uninstall. Deletion is an explicit coin:purge operation.
    }
};
