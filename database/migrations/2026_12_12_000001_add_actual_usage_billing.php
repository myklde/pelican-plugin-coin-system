<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('coin_usage_samples')) {
            Schema::create('coin_usage_samples', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('server_id');
                $table->char('server_uuid', 36);
                $table->unsignedInteger('owner_id');
                $table->unsignedInteger('node_id')->nullable();
                $table->dateTime('slot_at');
                $table->timestamp('measured_at');
                $table->string('state', 32)->default('unknown');
                $table->string('container_state', 32)->default('unknown');
                $table->string('status', 32)->default('missing');
                $table->boolean('node_ok')->default(false);
                $table->unsignedBigInteger('cpu_milli_percent')->nullable();
                $table->unsignedBigInteger('memory_bytes')->nullable();
                $table->unsignedBigInteger('memory_limit_bytes')->nullable();
                $table->unsignedBigInteger('disk_bytes')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->unique(['server_id', 'slot_at']);
                $table->index(['server_id', 'measured_at']);
                $table->index('measured_at');
                $table->index(['node_id', 'measured_at']);
            });
        }

        if (Schema::hasTable('coin_billing_charges')) {
            $columns = [
                'usage_basis' => fn (Blueprint $table) => $table->string('usage_basis', 16)->default('allocated'),
                'cpu_seconds' => fn (Blueprint $table) => $table->unsignedSmallInteger('cpu_seconds')->default(0),
                'memory_seconds' => fn (Blueprint $table) => $table->unsignedSmallInteger('memory_seconds')->default(0),
                'disk_seconds' => fn (Blueprint $table) => $table->unsignedSmallInteger('disk_seconds')->default(0),
                'billed_seconds' => fn (Blueprint $table) => $table->unsignedSmallInteger('billed_seconds')->default(60),
                'cpu_milli_percent' => fn (Blueprint $table) => $table->unsignedBigInteger('cpu_milli_percent')->default(0),
                'memory_bytes' => fn (Blueprint $table) => $table->unsignedBigInteger('memory_bytes')->default(0),
                'disk_bytes' => fn (Blueprint $table) => $table->unsignedBigInteger('disk_bytes')->default(0),
                'sample_count' => fn (Blueprint $table) => $table->unsignedSmallInteger('sample_count')->default(0),
            ];

            foreach ($columns as $name => $definition) {
                if (! Schema::hasColumn('coin_billing_charges', $name)) {
                    Schema::table('coin_billing_charges', function (Blueprint $table) use ($definition): void {
                        $definition($table);
                    });
                }
            }
        }

        if (Schema::hasTable('coin_billing_state') && ! Schema::hasColumn('coin_billing_state', 'rounding_residual_micros')) {
            Schema::table('coin_billing_state', function (Blueprint $table) {
                $table->decimal('rounding_residual_micros', 30, 12)->default(0);
            });
        }
    }

    public function down(): void
    {
        // Never drop coin usage history on uninstall. Deletion is an explicit coin:purge operation.
    }
};
