<?php

namespace CoinSystem\Console\Commands;

use App\Models\Server;
use App\Services\Servers\ServerDeletionService;
use CoinSystem\Models\BillingState;
use CoinSystem\Models\DeletedServer;
use CoinSystem\Models\Wallet;
use CoinSystem\Services\Billing\BillingStateService;
use CoinSystem\Services\Billing\SuspensionManager;
use CoinSystem\Services\Ledger\LedgerService;
use CoinSystem\Services\Notifications\NotificationService;
use CoinSystem\Services\Settings\SettingsRepository;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;

class EnforceCommand extends Command
{
    protected $signature = 'coin:enforce {--dry-run : Show what would be deleted}';

    protected $description = 'Enforce scheduled deletion for payment-suspended servers.';

    public function handle(
        BillingStateService $states,
        LedgerService $ledger,
        NotificationService $notifications,
        SettingsRepository $settings,
        SuspensionManager $suspension,
        ServerDeletionService $deletion,
    ): int {
        if (! $settings->bool('billing.enabled', false)) {
            $this->info('Billing is disabled; no enforcement was run.');

            return self::SUCCESS;
        }

        $dryRun = (bool) $this->option('dry-run');
        $processed = 0;
        $pending = 0;
        $autoDeleteMinutes = max(0, $settings->int('billing.auto_delete_minutes', 0));
        $autoUnlockEnabled = $settings->bool('billing.auto_unlock_enabled', true);

        if ($autoDeleteMinutes <= 0) {
            BillingState::query()
                ->where('status', 'payment_suspended')
                ->where('suspend_source', 'coin_payment')
                ->whereNotNull('scheduled_delete_at')
                ->update(['scheduled_delete_at' => null, 'delete_pending_since' => null, 'delete_attempts' => 0]);

            $this->info('Auto-delete is disabled; no scheduled deletions were processed.');

            return self::SUCCESS;
        }

        BillingState::query()
            ->where('status', 'payment_suspended')
            ->where('suspend_source', 'coin_payment')
            ->chunkById(100, function ($statesChunk) use ($states, $ledger, $notifications, $suspension, $deletion, $dryRun, $autoDeleteMinutes, $autoUnlockEnabled, &$processed, &$pending): void {
                foreach ($statesChunk as $state) {
                    // The deadline is always derived from the original payment-suspension
                    // time. This backfills states created before auto-delete was enabled
                    // and applies setting changes to already suspended servers.
                    $deadline = $this->deadlineFor($state, $autoDeleteMinutes);

                    if ($state->scheduled_delete_at === null || $state->scheduled_delete_at->getTimestamp() !== $deadline->getTimestamp()) {
                        if (! $dryRun) {
                            $state->forceFill(['scheduled_delete_at' => $deadline])->save();
                        }

                        $state->setAttribute('scheduled_delete_at', $deadline);
                    }

                    $server = Server::query()->find($state->server_id);

                    if (! $server) {
                        if (! $dryRun) {
                            $states->markDeleted($state);
                        }

                        continue;
                    }

                    $wallet = Wallet::query()->where('user_id', $server->owner_id)->first();

                    if ($wallet?->isFrozen() || $state->deletion_paused_at !== null) {
                        // Freeze pauses the deletion countdown; review after unfreeze.
                        continue;
                    }

                    // Only a server the panel still considers suspended is eligible.
                    if (! $server->isSuspended()) {
                        continue;
                    }

                    // If the balance is sufficient, let the normal auto-unlock path
                    // clear the suspension and the scheduled deletion. If Wings/API
                    // fails, do not delete a server the user has already funded.
                    if ($autoUnlockEnabled && $suspension->autoUnlockState($state)) {
                        $this->line("Unlocked funded server {$server->id}; deletion cancelled.");
                        continue;
                    }

                    $required = $suspension->autoUnlockRequiredMicros($server);
                    $balance = $ledger->balances((int) $server->owner_id)['available'];

                    if ($autoUnlockEnabled && $balance >= $required) {
                        $pending++;
                        $state->forceFill([
                            'suspended_reason' => 'auto_unlock_pending: sufficient balance, unlock retry required',
                        ])->save();
                        $this->warn("Deletion held for server {$server->id}: balance is sufficient but auto-unlock has not completed.");
                        continue;
                    }

                    if ($deadline->isFuture()) {
                        continue;
                    }

                    $processed++;

                    if ($dryRun) {
                        $this->line("Would delete server {$server->id} ({$server->name}).");
                        continue;
                    }

                    try {
                        $deletion->handle($server);
                        $states->markDeleted($state);
                        DeletedServer::query()->updateOrCreate(
                            ['server_id' => (int) $server->id],
                            [
                                'server_uuid' => $server->uuid,
                                'owner_id' => (int) $server->owner_id,
                                'node_id' => (int) $server->node_id,
                                'reason' => 'auto_unpaid',
                                'deleted_at' => now('UTC'),
                            ]
                        );
                        $notifications->toUser($server->owner_id, 'deletion_done', 'Server deleted', 'Your unpaid server "' . $server->name . '" was deleted.', 'deletion_done:' . $server->id);
                        $this->line("Deleted server {$server->id}.");
                    } catch (\Throwable $exception) {
                        report($exception);
                        $state->forceFill([
                            'delete_pending_since' => $state->delete_pending_since ?? now('UTC'),
                            'delete_attempts' => (int) $state->delete_attempts + 1,
                            'suspended_reason' => 'delete_pending: ' . mb_substr($exception->getMessage(), 0, 220),
                        ])->save();

                        $notifications->toAdmins('deletion_failed', 'Server deletion failed', 'Server ' . $server->id . ' (' . $server->name . ') could not be deleted: ' . $exception->getMessage(), 'deletion_failed:' . $server->id . ':' . now('UTC')->toDateString());
                        $this->error("Deletion failed for server {$server->id}: {$exception->getMessage()}");
                    }
                }
            });

        $this->info('Processed ' . $processed . ' scheduled deletion(s); held ' . $pending . ' funded server(s).');

        return self::SUCCESS;
    }

    private function deadlineFor(BillingState $state, int $minutes): CarbonInterface
    {
        $start = $state->suspended_at ?? $state->created_at ?? now('UTC');

        return $start->copy()->addMinutes($minutes);
    }
}
