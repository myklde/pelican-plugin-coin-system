<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->createSettings();
        $this->createWallets();
        $this->createLedger();
        $this->createBonus();
        $this->createTariffs();
        $this->createBilling();
        $this->createOperations();
        $this->createAuditAndHealth();
        $this->addChecksAndTriggers();
    }

    public function down(): void
    {
        // Never drop coin data on uninstall. Deletion is an explicit coin:purge operation.
    }

    private function createSettings(): void
    {
        if (! Schema::hasTable('coin_settings')) {
            Schema::create('coin_settings', function (Blueprint $table) {
                $table->string('key', 120)->primary();
                $table->json('value')->nullable();
                $table->string('type', 16)->default('string');
                $table->unsignedInteger('updated_by')->nullable();
                $table->timestamps();
                $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();
            });
        }
    }

    private function createWallets(): void
    {
        if (! Schema::hasTable('coin_wallets')) {
            Schema::create('coin_wallets', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('user_id')->unique();
                $table->unsignedBigInteger('regular_micros')->default(0);
                $table->unsignedBigInteger('bonus_micros')->default(0);
                $table->timestamp('frozen_at')->nullable();
                $table->unsignedInteger('frozen_by')->nullable();
                $table->string('freeze_reason', 255)->nullable();
                $table->timestamp('transfers_blocked_at')->nullable();
                $table->unsignedInteger('transfers_blocked_by')->nullable();
                $table->string('transfers_reason', 255)->nullable();
                $table->timestamp('topups_blocked_at')->nullable();
                $table->string('topups_reason', 255)->nullable();
                $table->timestamp('billing_blocked_at')->nullable();
                $table->string('billing_reason', 255)->nullable();
                $table->unsignedInteger('version')->default(0);
                $table->timestamp('last_activity_at')->nullable();
                $table->timestamps();

                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->foreign('frozen_by')->references('id')->on('users')->nullOnDelete();
                $table->foreign('transfers_blocked_by')->references('id')->on('users')->nullOnDelete();
            });
        }
    }

    private function createLedger(): void
    {
        if (! Schema::hasTable('coin_ledger_tx')) {
            Schema::create('coin_ledger_tx', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('type', 32);
                $table->unsignedInteger('user_id')->nullable();
                $table->char('user_uuid', 36)->nullable();
                $table->string('username', 255)->nullable();
                $table->unsignedInteger('server_id')->nullable();
                $table->char('server_uuid', 36)->nullable();
                $table->bigInteger('amount_micros')->default(0);
                $table->bigInteger('regular_delta')->default(0);
                $table->bigInteger('bonus_delta')->default(0);
                $table->json('meta')->nullable();
                $table->unsignedInteger('actor_id')->nullable();
                $table->string('actor_kind', 16)->default('user');
                $table->string('idempotency_key', 160)->unique();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['user_id', 'created_at']);
                $table->index(['type', 'created_at']);
                $table->index(['server_id', 'created_at']);
            });
        }

        if (! Schema::hasTable('coin_ledger_entries')) {
            Schema::create('coin_ledger_entries', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('tx_id');
                $table->unsignedInteger('user_id')->nullable();
                $table->char('user_uuid', 36)->nullable();
                $table->unsignedBigInteger('wallet_id')->nullable();
                $table->string('account', 16)->default('regular');
                $table->bigInteger('amount_micros');
                $table->unsignedBigInteger('balance_after_micros');
                $table->unsignedInteger('server_id')->nullable();
                $table->unsignedBigInteger('bonus_grant_id')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['user_id', 'created_at']);
                $table->index('tx_id');
                $table->index(['server_id', 'created_at']);
                $table->index('bonus_grant_id');
            });
        }
    }

    private function createBonus(): void
    {
        if (! Schema::hasTable('coin_bonus_grants')) {
            Schema::create('coin_bonus_grants', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('user_id');
                $table->unsignedBigInteger('amount_micros');
                $table->unsignedBigInteger('remaining_micros');
                $table->timestamp('expires_at')->nullable();
                $table->string('source', 24)->default('admin');
                $table->string('reason', 255)->nullable();
                $table->unsignedInteger('created_by')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->timestamp('expired_at')->nullable();
                $table->timestamps();

                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
                $table->index(['user_id', 'expires_at']);
            });
        }

        if (! Schema::hasTable('coin_bonus_usages')) {
            Schema::create('coin_bonus_usages', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('grant_id');
                $table->unsignedBigInteger('ledger_entry_id');
                $table->unsignedBigInteger('amount_micros');
                $table->timestamp('created_at')->useCurrent();

                $table->foreign('grant_id')->references('id')->on('coin_bonus_grants')->cascadeOnDelete();
                $table->unique(['ledger_entry_id', 'grant_id']);
            });
        }

        if (! Schema::hasTable('coin_signup_grants')) {
            Schema::create('coin_signup_grants', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('user_id')->unique();
                $table->unsignedBigInteger('amount_micros');
                $table->timestamp('granted_at')->nullable();
                $table->unsignedBigInteger('ledger_tx_id')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            });
        }
    }

    private function createTariffs(): void
    {
        if (! Schema::hasTable('coin_tariffs')) {
            Schema::create('coin_tariffs', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('name', 120)->unique();
                $table->boolean('is_default')->default(false);
                $table->boolean('enabled')->default(true);
                $table->unsignedBigInteger('memory_price_micros')->default(0);
                $table->unsignedBigInteger('cpu_price_micros')->default(0);
                $table->unsignedBigInteger('disk_price_micros')->default(0);
                $table->unsignedInteger('unlimited_memory_mib')->default(0);
                $table->unsignedInteger('unlimited_cpu_percent')->default(0);
                $table->unsignedInteger('unlimited_disk_mib')->default(0);
                $table->unsignedInteger('created_by')->nullable();
                $table->timestamps();
                $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            });
        }

        if (! Schema::hasTable('coin_tariff_prices')) {
            Schema::create('coin_tariff_prices', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('tariff_id');
                $table->dateTime('effective_from');
                $table->unsignedBigInteger('memory_price_micros')->default(0);
                $table->unsignedBigInteger('cpu_price_micros')->default(0);
                $table->unsignedBigInteger('disk_price_micros')->default(0);
                $table->string('note', 255)->nullable();
                $table->unsignedInteger('created_by')->nullable();
                $table->timestamp('created_at')->useCurrent();
                $table->foreign('tariff_id')->references('id')->on('coin_tariffs')->cascadeOnDelete();
                $table->unique(['tariff_id', 'effective_from']);
            });
        }

        if (! Schema::hasTable('coin_server_tariffs')) {
            Schema::create('coin_server_tariffs', function (Blueprint $table) {
                $table->unsignedInteger('server_id')->primary();
                $table->unsignedBigInteger('tariff_id');
                $table->unsignedInteger('set_by')->nullable();
                $table->timestamp('set_at')->nullable();
                $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
                $table->foreign('tariff_id')->references('id')->on('coin_tariffs')->restrictOnDelete();
                $table->foreign('set_by')->references('id')->on('users')->nullOnDelete();
                $table->index('tariff_id');
            });
        }
    }

    private function createBilling(): void
    {
        if (! Schema::hasTable('coin_billing_state')) {
            Schema::create('coin_billing_state', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('server_id')->nullable()->unique();
                $table->char('server_uuid', 36);
                $table->unsignedInteger('owner_id');
                $table->unsignedInteger('node_id')->nullable();
                $table->dateTime('cursor_minute')->nullable();
                $table->string('status', 32)->default('active');
                $table->string('suspend_source', 24)->default('none');
                $table->timestamp('suspended_at')->nullable();
                $table->string('suspended_reason', 255)->nullable();
                $table->unsignedTinyInteger('warning_level')->default(0);
                $table->timestamp('last_warning_at')->nullable();
                $table->timestamp('grace_until')->nullable();
                $table->timestamp('scheduled_delete_at')->nullable();
                $table->timestamp('delete_pending_since')->nullable();
                $table->timestamp('deletion_paused_at')->nullable();
                $table->unsignedSmallInteger('delete_attempts')->default(0);
                $table->timestamp('last_billed_at')->nullable();
                $table->unsignedBigInteger('last_charge_micros')->default(0);
                $table->string('last_state', 32)->nullable();
                $table->timestamp('last_state_at')->nullable();
                $table->timestamps();
                $table->foreign('server_id')->references('id')->on('servers')->nullOnDelete();
                $table->index('status');
                $table->index('cursor_minute');
                $table->index('owner_id');
            });
        }

        if (! Schema::hasTable('coin_billing_charges')) {
            Schema::create('coin_billing_charges', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('server_id')->nullable();
                $table->char('server_uuid', 36);
                $table->unsignedInteger('owner_id');
                $table->unsignedInteger('node_id')->nullable();
                $table->dateTime('minute_at');
                $table->string('container_state', 32);
                $table->unsignedInteger('memory_mib')->default(0);
                $table->unsignedInteger('cpu_percent')->default(0);
                $table->unsignedInteger('disk_mib')->default(0);
                $table->unsignedBigInteger('tariff_id')->nullable();
                $table->unsignedBigInteger('price_version_id')->nullable();
                $table->unsignedBigInteger('memory_price_micros')->default(0);
                $table->unsignedBigInteger('cpu_price_micros')->default(0);
                $table->unsignedBigInteger('disk_price_micros')->default(0);
                $table->unsignedBigInteger('memory_charge_micros')->default(0);
                $table->unsignedBigInteger('cpu_charge_micros')->default(0);
                $table->unsignedBigInteger('disk_charge_micros')->default(0);
                $table->unsignedBigInteger('total_micros')->default(0);
                $table->unsignedBigInteger('claim_micros')->default(0);
                $table->boolean('assumed_running')->default(false);
                $table->string('suppressed_reason', 32)->nullable();
                $table->unsignedBigInteger('ledger_tx_id')->nullable();
                $table->timestamp('created_at')->useCurrent();
                $table->foreign('server_id')->references('id')->on('servers')->nullOnDelete();
                $table->unique(['server_id', 'minute_at']);
                $table->index('minute_at');
                $table->index(['owner_id', 'minute_at']);
            });
        }

        if (! Schema::hasTable('coin_billing_periods')) {
            Schema::create('coin_billing_periods', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('server_id')->nullable();
                $table->char('server_uuid', 36);
                $table->unsignedInteger('owner_id');
                $table->date('period_date');
                $table->unsignedInteger('minutes_billed')->default(0);
                $table->unsignedInteger('minutes_suppressed')->default(0);
                $table->unsignedBigInteger('memory_micros')->default(0);
                $table->unsignedBigInteger('cpu_micros')->default(0);
                $table->unsignedBigInteger('disk_micros')->default(0);
                $table->unsignedBigInteger('total_micros')->default(0);
                $table->timestamp('closed_at')->nullable();
                $table->foreign('server_id')->references('id')->on('servers')->nullOnDelete();
                $table->unique(['server_id', 'period_date']);
                $table->index(['owner_id', 'period_date']);
            });
        }

        if (! Schema::hasTable('coin_billing_gaps')) {
            Schema::create('coin_billing_gaps', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('scope', 16);
                $table->unsignedInteger('server_id')->nullable();
                $table->char('server_uuid', 36)->nullable();
                $table->unsignedInteger('node_id')->nullable();
                $table->dateTime('from_minute');
                $table->dateTime('to_minute');
                $table->string('reason', 32);
                $table->json('detail')->nullable();
                $table->unsignedInteger('minutes')->default(0);
                $table->timestamp('resolved_at')->nullable();
                $table->timestamp('created_at')->useCurrent();
                $table->string('dedupe_key', 160)->unique();
                $table->foreign('server_id')->references('id')->on('servers')->nullOnDelete();
                $table->index('created_at');
                $table->index('reason');
                $table->index(['server_id', 'from_minute']);
            });
        }

        if (! Schema::hasTable('coin_billing_runs')) {
            Schema::create('coin_billing_runs', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->dateTime('target_minute');
                $table->timestamp('started_at')->nullable();
                $table->timestamp('finished_at')->nullable();
                $table->string('status', 16)->default('running');
                $table->unsignedInteger('servers_seen')->default(0);
                $table->unsignedInteger('servers_charged')->default(0);
                $table->unsignedInteger('servers_suppressed')->default(0);
                $table->unsignedInteger('errors')->default(0);
                $table->json('detail')->nullable();
                $table->timestamp('created_at')->useCurrent();
                $table->index(['target_minute', 'status']);
            });
        }
    }

    private function createOperations(): void
    {
        if (! Schema::hasTable('coin_exclusions')) {
            Schema::create('coin_exclusions', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('scope', 16);
                $table->unsignedInteger('target_id');
                $table->string('reason', 255);
                $table->unsignedInteger('created_by')->nullable();
                $table->dateTime('revoked_at')->default('1970-01-01 00:00:00');
                $table->timestamp('created_at')->useCurrent();
                $table->unique(['scope', 'target_id', 'revoked_at']);
                $table->index('target_id');
            });
        }

        if (! Schema::hasTable('coin_maintenance_windows')) {
            Schema::create('coin_maintenance_windows', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('scope', 16)->default('global');
                $table->unsignedInteger('node_id')->nullable();
                $table->dateTime('starts_at');
                $table->dateTime('ends_at');
                $table->string('reason', 255);
                $table->unsignedInteger('created_by')->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->timestamp('created_at')->useCurrent();
                $table->foreign('node_id')->references('id')->on('nodes')->nullOnDelete();
                $table->index(['starts_at', 'ends_at']);
            });
        }

        if (! Schema::hasTable('coin_transfers')) {
            Schema::create('coin_transfers', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('from_user_id')->nullable();
                $table->unsignedInteger('to_user_id')->nullable();
                $table->unsignedBigInteger('amount_micros');
                $table->string('note', 255)->nullable();
                $table->string('status', 16)->default('completed');
                $table->string('failure_reason', 255)->nullable();
                $table->string('idempotency_key', 160)->unique();
                $table->unsignedBigInteger('ledger_tx_out')->nullable();
                $table->unsignedBigInteger('ledger_tx_in')->nullable();
                $table->timestamp('created_at')->useCurrent();
                $table->foreign('from_user_id')->references('id')->on('users')->nullOnDelete();
                $table->foreign('to_user_id')->references('id')->on('users')->nullOnDelete();
                $table->index(['from_user_id', 'created_at']);
                $table->index(['to_user_id', 'created_at']);
            });
        }

        if (! Schema::hasTable('coin_topup_requests')) {
            Schema::create('coin_topup_requests', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('user_id')->nullable();
                $table->unsignedInteger('amount_eur_cents');
                $table->unsignedBigInteger('rate_micros_per_eur_cent');
                $table->unsignedBigInteger('coins_micros');
                $table->string('method', 80);
                $table->string('reference', 255)->nullable();
                $table->text('note')->nullable();
                $table->string('status', 16)->default('pending');
                $table->unsignedInteger('reviewed_by')->nullable();
                $table->timestamp('reviewed_at')->nullable();
                $table->text('review_note')->nullable();
                $table->timestamp('quote_expires_at')->nullable();
                $table->unsignedBigInteger('ledger_tx_id')->nullable();
                $table->unsignedBigInteger('reversal_tx_id')->nullable();
                $table->timestamps();
                $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
                $table->foreign('reviewed_by')->references('id')->on('users')->nullOnDelete();
                $table->index(['status', 'created_at']);
                $table->index(['user_id', 'created_at']);
            });
        }

        if (! Schema::hasTable('coin_claims')) {
            Schema::create('coin_claims', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('user_id');
                $table->unsignedBigInteger('amount_micros');
                $table->unsignedBigInteger('remaining_micros');
                $table->string('source_type', 32);
                $table->unsignedBigInteger('source_id')->nullable();
                $table->string('reason', 255);
                $table->timestamp('created_at')->useCurrent();
                $table->timestamp('settled_at')->nullable();
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->index(['user_id', 'settled_at']);
            });
        }
    }

    private function createAuditAndHealth(): void
    {
        if (! Schema::hasTable('coin_audit_log')) {
            Schema::create('coin_audit_log', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('actor_id')->nullable();
                $table->char('actor_uuid', 36)->nullable();
                $table->string('actor_kind', 16)->default('system');
                $table->string('action', 80);
                $table->string('subject_type', 80)->nullable();
                $table->unsignedBigInteger('subject_id')->nullable();
                $table->json('before')->nullable();
                $table->json('after')->nullable();
                $table->string('reason', 255)->nullable();
                $table->string('ip', 45)->nullable();
                $table->char('request_id', 36)->nullable();
                $table->timestamp('created_at')->useCurrent();
                $table->index(['action', 'created_at']);
                $table->index(['subject_type', 'subject_id']);
                $table->index(['actor_id', 'created_at']);
            });
        }

        if (! Schema::hasTable('coin_health_checks')) {
            Schema::create('coin_health_checks', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('name', 80);
                $table->string('status', 16);
                $table->string('message', 255);
                $table->json('payload')->nullable();
                $table->timestamp('created_at')->useCurrent();
                $table->index(['name', 'created_at']);
            });
        }

        if (! Schema::hasTable('coin_update_backups')) {
            Schema::create('coin_update_backups', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('filename', 255);
                $table->unsignedBigInteger('bytes');
                $table->char('sha256', 64);
                $table->string('version_from', 32);
                $table->string('version_to', 32)->nullable();
                $table->string('status', 16)->default('running');
                $table->text('error')->nullable();
                $table->timestamp('created_at')->useCurrent();
            });
        }

        if (! Schema::hasTable('coin_deleted_servers')) {
            Schema::create('coin_deleted_servers', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('server_id');
                $table->char('server_uuid', 36);
                $table->unsignedInteger('owner_id');
                $table->unsignedInteger('node_id');
                $table->string('reason', 24);
                $table->timestamp('deleted_at')->useCurrent();
                $table->index(['node_id', 'deleted_at']);
            });
        }

        if (! Schema::hasTable('coin_notification_dedupe')) {
            Schema::create('coin_notification_dedupe', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('user_id');
                $table->string('type', 80);
                $table->string('dedupe_key', 160);
                $table->timestamp('sent_at')->useCurrent();
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->unique(['user_id', 'type', 'dedupe_key']);
            });
        }
    }

    private function addChecksAndTriggers(): void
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

        foreach ($checks as $table => $constraints) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            foreach ($constraints as $name => $expression) {
                try {
                    DB::statement("ALTER TABLE `{$table}` ADD CONSTRAINT `{$name}` CHECK ({$expression})");
                } catch (\Throwable) {
                    // Constraint already exists (reinstall/update) or driver limitation.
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
                try {
                    DB::unprepared("CREATE TRIGGER `{$name}` BEFORE {$operation} ON `{$table}` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$message}'");
                } catch (\Throwable) {
                    // Trigger already exists or insufficient privileges (logged by the panel).
                }
            }
        }
    }
};
