<?php

namespace CoinSystem\Services\Billing;

use App\Enums\ServerState;
use App\Enums\SuspendAction;
use App\Models\Server;
use App\Services\Servers\SuspensionService;
use CoinSystem\Models\BillingState;
use CoinSystem\Models\Wallet;
use CoinSystem\Services\Audit\AuditLogger;
use CoinSystem\Services\Ledger\LedgerService;
use CoinSystem\Services\Notifications\NotificationService;
use CoinSystem\Services\Settings\SettingsRepository;
use Throwable;

class SuspensionManager
{
    public function __construct(
        private readonly SuspensionService $suspension,
        private readonly BillingStateService $states,
        private readonly AuditLogger $audit,
        private readonly PricingService $pricing,
        private readonly SettingsRepository $settings,
        private readonly NotificationService $notifications,
    ) {}

    public function suspendForPayment(Server $server, BillingState $state, string $reason): bool
    {
        try {
            $this->suspension->handle($server, SuspendAction::Suspend);
            $state->forceFill([
                'suspended_at' => $state->suspended_at ?? now('UTC'),
                'suspended_reason' => $reason,
            ])->save();

            $this->audit->log('billing.payment_suspend', 'server', (int) $server->id, [], ['reason' => $reason], $reason, null, 'scheduler');

            return true;
        } catch (Throwable $exception) {
            report($exception);
            $state->forceFill(['suspended_reason' => 'pending: ' . mb_substr($exception->getMessage(), 0, 240)])->save();

            return false;
        }
    }

    public function suspendFrozen(Server $server, BillingState $state): bool
    {
        $this->states->markFrozen($state);

        return $this->suspendForPayment($server, $state, 'Wallet frozen');
    }

    public function unlock(Server $server, BillingState $state, ?int $actorId, string $reason): bool
    {
        $previous = $state->status;

        try {
            $this->suspension->handle($server, SuspendAction::Unsuspend);
            $this->states->markActive($state);
            $this->audit->log('billing.unlock', 'server', (int) $server->id, ['status' => $previous], ['status' => 'active'], $reason, $actorId, $actorId ? 'admin' : 'scheduler');

            return true;
        } catch (Throwable $exception) {
            report($exception);

            // Core updates the panel status before syncing Wings. If Wings was unreachable,
            // the server is already unsuspended; do not leave the billing state stuck.
            $fresh = $server->fresh();

            if ($fresh !== null && $fresh->status !== ServerState::Suspended) {
                $this->states->markActive($state);
                $this->audit->log('billing.unlock_partial', 'server', (int) $server->id, ['status' => $previous], ['status' => 'active', 'daemon_sync' => false], $reason . ' (Wings sync failed; server remains stopped)', $actorId, $actorId ? 'admin' : 'scheduler');

                return true;
            }

            $this->audit->log('billing.unlock_failed', 'server', (int) $server->id, [], ['error' => $exception->getMessage()], $reason, $actorId, 'admin');

            return false;
        }
    }

    /**
     * Unlock payment-suspended servers for one user when the balance is sufficient.
     * Manual and frozen suspensions are never touched.
     */
    public function autoUnlockForUser(int $userId): int
    {
        if (! $this->settings->bool('billing.enabled', false) || ! $this->autoUnlockEnabled()) {
            return 0;
        }

        $unlocked = 0;

        BillingState::query()
            ->where('owner_id', $userId)
            ->where('status', 'payment_suspended')
            ->where('suspend_source', 'coin_payment')
            ->whereNotNull('server_id')
            ->chunkById(100, function ($states) use (&$unlocked): void {
                foreach ($states as $state) {
                    if ($this->autoUnlockState($state)) {
                        $unlocked++;
                    }
                }
            });

        return $unlocked;
    }

    /** @return array{checked:int,unlocked:int,skipped:int,errors:int} */
    public function autoUnlockAll(): array
    {
        if (! $this->settings->bool('billing.enabled', false) || ! $this->autoUnlockEnabled()) {
            return ['checked' => 0, 'unlocked' => 0, 'skipped' => 0, 'errors' => 0];
        }

        $result = ['checked' => 0, 'unlocked' => 0, 'skipped' => 0, 'errors' => 0];

        BillingState::query()
            ->where('status', 'payment_suspended')
            ->where('suspend_source', 'coin_payment')
            ->whereNotNull('server_id')
            ->chunkById(100, function ($states) use (&$result): void {
                foreach ($states as $state) {
                    $result['checked']++;

                    if ($this->autoUnlockState($state)) {
                        $result['unlocked']++;
                    } else {
                        $result['skipped']++;
                    }
                }
            });

        return $result;
    }

    public function autoUnlockState(BillingState $state): bool
    {
        if (! $this->autoUnlockEnabled()) {
            return false;
        }

        if ($state->status !== 'payment_suspended' || $state->suspend_source !== 'coin_payment' || ! $state->server_id) {
            return false;
        }

        $server = Server::query()->find($state->server_id);

        if (! $server || $server->status !== ServerState::Suspended) {
            return false;
        }

        $wallet = Wallet::query()->where('user_id', (int) $server->owner_id)->first();

        if ($wallet?->isFrozen()) {
            return false;
        }

        if (! $this->settings->bool('billing.enabled', false) || $this->settings->bool('billing.maintenance', false) || $this->settings->bool('billing.paused', false)) {
            return false;
        }

        $required = $this->autoUnlockRequiredMicros($server);
        $balance = app(LedgerService::class)->balances((int) $server->owner_id)['available'];

        if ($balance < $required) {
            return false;
        }

        if (! $this->unlock($server, $state, null, 'Automatic unlock after sufficient credit')) {
            $this->audit->log('billing.auto_unlock_failed', 'server', (int) $server->id, [], ['required_micros' => $required, 'available_micros' => $balance], 'Automatic unlock failed', null, 'scheduler');

            return false;
        }

        $state->forceFill([
            'last_charge_micros' => 0,
            'last_state' => 'auto_unlock',
            'last_state_at' => now('UTC'),
        ])->save();

        $this->notifications->toUser(
            (int) $server->owner_id,
            'payment_unlocked',
            'Server payment suspension lifted',
            'Your server "' . $server->name . '" was automatically unsuspended because your balance is sufficient. It was not started automatically.',
            'payment_unlocked:' . $server->id . ':' . now('UTC')->toDateString()
        );

        $this->notifications->toAdmins(
            'billing_auto_unlock',
            'Server automatically unsuspended',
            'Server ' . $server->id . ' (' . $server->name . ') was automatically unsuspended after a coin credit.',
            'billing_auto_unlock:' . $server->id . ':' . now('UTC')->toDateString()
        );

        return true;
    }

    public function autoUnlockRequiredMicros(Server $server): int
    {
        $minimum = max(0, $this->settings->int('billing.unlock_min_micros', 0));
        $minutes = max(0, $this->settings->int('billing.auto_unlock_minutes', 60));
        $quote = $this->pricing->quoteForUnits((int) $server->memory, (int) $server->cpu, (int) $server->disk);
        $hourly = $this->pricing->hourlyFromQuote($quote);
        $runway = intdiv($hourly * $minutes, 60);

        return max(1, $minimum, $runway);
    }

    private function autoUnlockEnabled(): bool
    {
        return $this->settings->bool('billing.auto_unlock_enabled', true);
    }

    /** @return array{checked:int,resuspended:int,manual_detected:int,errors:int} */
    public function reconcile(): array
    {
        $result = ['checked' => 0, 'unlocked' => 0, 'resuspended' => 0, 'manual_detected' => 0, 'errors' => 0];

        if (! $this->settings->bool('billing.enabled', false)) {
            return $result;
        }

        $unlocked = $this->autoUnlockAll();
        $result['unlocked'] = $unlocked['unlocked'];

        BillingState::query()->whereNotNull('server_id')->chunkById(200, function ($states) use (&$result): void {
            foreach ($states as $state) {
                $result['checked']++;
                $server = Server::query()->find($state->server_id);

                if (! $server) {
                    continue;
                }

                if ($state->status === 'payment_suspended' && $server->status !== ServerState::Suspended) {
                    if ($this->suspendForPayment($server, $state, 'Payment suspension reconciliation')) {
                        $result['resuspended']++;
                    } else {
                        $result['errors']++;
                    }
                } elseif ($state->status === 'frozen' && $server->status !== ServerState::Suspended) {
                    // Frozen wallets never auto-resume; re-suspend after an external unlock.
                    if ($this->suspendFrozen($server, $state)) {
                        $result['resuspended']++;
                    } else {
                        $result['errors']++;
                    }
                } elseif ($state->status === 'manually_suspended' && $server->status !== ServerState::Suspended) {
                    // Admin released the manual suspension in the panel; stop suppressing billing.
                    $this->states->markActive($state);
                    $this->audit->log('suspension.manual_released', 'server', (int) $server->id, ['status' => 'manually_suspended'], ['status' => 'active'], 'External manual release detected', null, 'scheduler');
                    $result['manual_detected']++;
                }
            }
        });

        return $result;
    }

    public function freezeWallet(\CoinSystem\Models\Wallet $wallet, ?int $actorId = null, string $reason = 'Wallet frozen'): int
    {
        if (! $this->settings->bool('billing.enabled', false)) {
            return 0;
        }

        $suspended = 0;

        Server::query()
            ->where('owner_id', $wallet->user_id)
            ->chunkById(100, function ($servers) use ($wallet, $reason, &$suspended): void {
                foreach ($servers as $server) {
                    // Create the billing state lazily so a never-billed server is covered too.
                    $state = $this->states->stateFor($server);

                    if ($this->suspendFrozen($server, $state)) {
                        $suspended++;
                    }

                    $state->forceFill([
                        'suspended_reason' => $reason,
                        'deletion_paused_at' => $state->scheduled_delete_at ? ($state->deletion_paused_at ?? now('UTC')) : $state->deletion_paused_at,
                    ])->save();
                }
            });

        return $suspended;
    }

    public function unfreezeWallet(\CoinSystem\Models\Wallet $wallet): void
    {
        \CoinSystem\Models\BillingState::query()
            ->where('owner_id', $wallet->user_id)
            ->whereNotNull('deletion_paused_at')
            ->chunkById(100, function ($states): void {
                foreach ($states as $state) {
                    $paused = $state->deletion_paused_at;
                    $deleteAt = $state->scheduled_delete_at;

                    if ($deleteAt && $paused) {
                        $deleteAt = $deleteAt->copy()->addSeconds(max(0, now('UTC')->diffInSeconds($paused)));
                    }

                    $state->forceFill([
                        'scheduled_delete_at' => $deleteAt,
                        'deletion_paused_at' => null,
                    ])->save();
                }
            });
    }
}
