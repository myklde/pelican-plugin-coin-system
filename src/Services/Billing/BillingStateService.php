<?php

namespace CoinSystem\Services\Billing;

use App\Enums\ServerState;
use App\Models\Server;
use CoinSystem\Models\BillingGap;
use CoinSystem\Models\BillingState;
use CoinSystem\Models\Exclusion;
use CoinSystem\Models\MaintenanceWindow;
use CoinSystem\Services\Settings\SettingsRepository;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

class BillingStateService
{
    public function __construct(private readonly SettingsRepository $settings) {}

    public function stateFor(Server $server): BillingState
    {
        $state = BillingState::query()->firstOrCreate(
            ['server_id' => (int) $server->id],
            [
                'server_uuid' => $server->uuid,
                'owner_id' => (int) $server->owner_id,
                'node_id' => (int) $server->node_id,
                'cursor_minute' => now('UTC')->startOfMinute()->subMinute(),
                'status' => 'active',
                'suspend_source' => 'none',
            ]
        );

        if ((int) $state->owner_id !== (int) $server->owner_id) {
            $from = $state->cursor_minute?->copy()->addMinute() ?? now('UTC')->startOfMinute();
            $to = now('UTC')->startOfMinute()->subMinute();

            if ($from <= $to) {
                $this->recordGap('server', $server, $from, $to, 'manual_pause', ['reason' => 'owner_changed'], 'owner:' . $server->id . ':' . $from->timestamp);
            }

            $state->forceFill([
                'owner_id' => (int) $server->owner_id,
                'node_id' => (int) $server->node_id,
                'server_uuid' => $server->uuid,
                'cursor_minute' => now('UTC')->startOfMinute()->subMinute(),
            ])->save();
        } elseif ((int) $state->node_id !== (int) $server->node_id) {
            $state->forceFill(['node_id' => (int) $server->node_id])->save();
        }

        if ($server->status === ServerState::Suspended && $state->suspend_source === 'none') {
            $state->forceFill([
                'status' => 'manually_suspended',
                'suspend_source' => 'panel',
                'suspended_at' => $state->suspended_at ?? now('UTC'),
                'suspended_reason' => 'Detected external suspension',
            ])->save();
        }

        return $state;
    }

    public function exclusionReason(Server $server): ?string
    {
        $targets = [
            ['scope' => 'server', 'target_id' => (int) $server->id],
            ['scope' => 'user', 'target_id' => (int) $server->owner_id],
            ['scope' => 'node', 'target_id' => (int) $server->node_id],
        ];

        foreach ($targets as $target) {
            $exclusion = Exclusion::query()
                ->where('scope', $target['scope'])
                ->where('target_id', $target['target_id'])
                ->where(function ($query): void {
                    $query->whereNull('revoked_at')->orWhere('revoked_at', '1970-01-01 00:00:00');
                })
                ->first();

            if ($exclusion) {
                return $target['scope'] . ': ' . $exclusion->reason;
            }
        }

        return null;
    }

    public function maintenanceReason(Server $server, CarbonInterface $at): ?string
    {
        if ($this->settings->bool('billing.maintenance', false) || $this->settings->bool('billing.paused', false)) {
            return 'plugin_maintenance';
        }

        $window = MaintenanceWindow::query()
            ->whereNull('cancelled_at')
            ->where('starts_at', '<=', $at)
            ->where('ends_at', '>=', $at)
            ->where(function ($query) use ($server): void {
                $query->where('scope', 'global')
                    ->orWhere(function ($query) use ($server): void {
                        $query->where('scope', 'node')->where('node_id', (int) $server->node_id);
                    });
            })
            ->first();

        return $window ? 'maintenance_window' : null;
    }

    public function recordGap(
        string $scope,
        ?Server $server,
        CarbonInterface $from,
        CarbonInterface $to,
        string $reason,
        array $detail = [],
        ?string $dedupeKey = null,
    ): BillingGap {
        $key = $dedupeKey ?? ($scope . ':' . ($server?->id ?? 'global') . ':' . $reason . ':' . $from->timestamp . ':' . $to->timestamp);

        $gap = BillingGap::query()->firstOrNew(['dedupe_key' => $key]);
        $newFrom = ($gap->exists && $gap->from_minute && $gap->from_minute->lt($from)) ? $gap->from_minute->copy() : $from->copy();
        $newTo = ($gap->exists && $gap->to_minute && $gap->to_minute->gt($to)) ? $gap->to_minute->copy() : $to->copy();
        $minutes = max(0, $newFrom->diffInMinutes($newTo) + 1);

        $gap->forceFill([
            'scope' => $scope,
            'server_id' => $server?->id,
            'server_uuid' => $server?->uuid,
            'node_id' => $server?->node_id,
            'from_minute' => $newFrom,
            'to_minute' => $newTo,
            'reason' => $reason,
            'detail' => array_merge($gap->detail ?? [], $detail),
            'minutes' => $minutes,
            'resolved_at' => null,
            'created_at' => $gap->created_at ?? now('UTC'),
        ])->save();

        return $gap;
    }

    public function closeGap(BillingGap $gap): void
    {
        $gap->forceFill(['resolved_at' => now('UTC')])->save();
    }

    public function markPaymentSuspended(BillingState $state, ?CarbonInterface $graceUntil, ?CarbonInterface $deleteAt, string $reason): void
    {
        $state->forceFill([
            'status' => 'payment_suspended',
            'suspend_source' => 'coin_payment',
            'suspended_at' => $state->suspended_at ?? now('UTC'),
            'suspended_reason' => Str::limit($reason, 250),
            'grace_until' => $graceUntil,
            'scheduled_delete_at' => $deleteAt,
        ])->save();
    }

    public function markActive(BillingState $state): void
    {
        $state->forceFill([
            'status' => 'active',
            'suspend_source' => 'none',
            'suspended_at' => null,
            'suspended_reason' => null,
            'grace_until' => null,
            'scheduled_delete_at' => null,
            'delete_pending_since' => null,
            'deletion_paused_at' => null,
            'delete_attempts' => 0,
        ])->save();
    }

    public function markManual(BillingState $state, string $reason): void
    {
        $state->forceFill([
            'status' => 'manually_suspended',
            'suspend_source' => 'coin_manual',
            'suspended_at' => now('UTC'),
            'suspended_reason' => Str::limit($reason, 250),
        ])->save();
    }

    public function markFrozen(BillingState $state): void
    {
        $state->forceFill([
            'status' => 'frozen',
            'suspend_source' => 'coin_frozen',
            'suspended_at' => $state->suspended_at ?? now('UTC'),
            'suspended_reason' => 'Wallet frozen',
        ])->save();
    }

    public function markDeleted(BillingState $state): void
    {
        $state->forceFill([
            'status' => 'deleted',
            'suspend_source' => 'none',
            'suspended_reason' => 'Server deleted',
            'scheduled_delete_at' => null,
            'delete_pending_since' => null,
        ])->save();
    }
}
