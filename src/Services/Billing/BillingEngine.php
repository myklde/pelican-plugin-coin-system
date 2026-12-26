<?php

namespace CoinSystem\Services\Billing;

use App\Enums\ServerState;
use App\Models\Server;
use Carbon\CarbonInterface;
use CoinSystem\Models\BillingCharge;
use CoinSystem\Models\BillingRun;
use CoinSystem\Models\BillingState;
use CoinSystem\Models\Claim;
use CoinSystem\Services\Ledger\LedgerService;
use CoinSystem\Services\Ledger\WalletService;
use CoinSystem\Services\Notifications\NotificationService;
use CoinSystem\Services\Settings\SettingsRepository;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class BillingEngine
{
    public function __construct(
        private readonly PricingService $pricing,
        private readonly BillingStateService $states,
        private readonly NodeStateCollector $collector,
        private readonly UsageService $usage,
        private readonly LedgerService $ledger,
        private readonly WalletService $wallets,
        private readonly SuspensionManager $suspension,
        private readonly NotificationService $notifications,
        private readonly SettingsRepository $settings,
    ) {}

    /** @return array<string, mixed> */
    public function run(?CarbonInterface $now = null, ?string $simulateState = null, bool $dryRun = false): array
    {
        $now = ($now ?? now('UTC'))->copy()->startOfMinute();
        $target = $now->copy()->subMinute();

        if (! $this->settings->bool('billing.enabled', false)) {
            return ['status' => 'disabled', 'target' => $target->toIso8601String()];
        }

        if ($this->settings->bool('billing.maintenance', false) || $this->settings->bool('billing.paused', false)) {
            if (! $dryRun) {
                // Maintenance time is explicitly exempt: advance cursors and record a visible gap.
                Server::query()->with('node')->orderBy('id')->chunk(200, function ($servers) use ($target): void {
                    foreach ($servers as $server) {
                        $state = $this->states->stateFor($server);
                        $from = $state->cursor_minute?->copy()->addMinute() ?? $target->copy();

                        if ($from->lte($target)) {
                            $this->states->recordGap('server', $server, $from, $target, 'maintenance', ['reason' => 'plugin_maintenance'], 'maintenance:' . $server->id);
                            $state->forceFill(['cursor_minute' => $target])->save();
                        }
                    }
                });
            }

            $this->touchHeartbeat(false, $dryRun);

            return ['status' => 'paused', 'target' => $target->toIso8601String()];
        }

        $run = null;
        if (! $dryRun) {
            $run = BillingRun::create([
                'target_minute' => $target,
                'started_at' => now('UTC'),
                'created_at' => now('UTC'),
                'status' => 'running',
            ]);
        }

        $this->touchHeartbeat(true, $dryRun);

        $servers = Server::query()->with('node')->orderBy('id')->get();
        $states = [];
        $candidates = [];

        foreach ($servers as $server) {
            $state = $this->states->stateFor($server);
            $states[(int) $server->id] = $state;

            if ($state->status === 'deleted') {
                continue;
            }

            if (! $state->cursor_minute || $state->cursor_minute->lt($target)) {
                $candidates[] = $server;
            }
        }

        $collected = $this->collector->collect(collect($candidates), $simulateState);
        $summary = [
            'status' => 'ok',
            'target' => $target->toIso8601String(),
            'seen' => count($candidates),
            'charged' => 0,
            'suppressed' => 0,
            'no_usage' => 0,
            'errors' => 0,
            'servers' => [],
        ];

        foreach ($candidates as $server) {
            $state = $states[(int) $server->id];

            try {
                $result = $this->processServer($server, $state, $collected, $target, $dryRun);
                $summary['servers'][(int) $server->id] = $result;

                if (($result['status'] ?? '') === 'charged') {
                    $summary['charged']++;
                } elseif (($result['status'] ?? '') === 'suppressed') {
                    $summary['suppressed']++;
                } elseif (($result['status'] ?? '') === 'no_usage') {
                    $summary['no_usage']++;
                }
            } catch (AlreadyBilledException) {
                $summary['servers'][(int) $server->id] = ['status' => 'already_billed'];
            } catch (\Throwable $exception) {
                report($exception);
                $summary['errors']++;
                $summary['status'] = 'partial';
                $this->states->recordGap(
                    'server',
                    $server,
                    ($state->cursor_minute ?? $target)->copy()->addMinute(),
                    $target,
                    'internal_error',
                    ['error' => $exception->getMessage()],
                    'error:' . $server->id . ':' . $target->timestamp
                );
            }
        }

        if ($run) {
            $run->forceFill([
                'finished_at' => now('UTC'),
                'status' => $summary['errors'] > 0 ? 'partial' : 'ok',
                'servers_seen' => $summary['seen'],
                'servers_charged' => $summary['charged'],
                'servers_suppressed' => $summary['suppressed'],
                'errors' => $summary['errors'],
                'detail' => $summary['servers'],
            ])->save();
        }

        $this->touchHeartbeat(false, $dryRun, $summary['errors'] === 0);

        return $summary;
    }

    /** @return array<string, mixed> */
    private function processServer(Server $server, BillingState $state, array $collected, CarbonInterface $target, bool $dryRun): array
    {
        $observed = $collected['servers'][(int) $server->id] ?? [
            'state' => 'unknown',
            'container_state' => 'unknown',
            'node_ok' => false,
            'usage' => [],
            'status' => 'missing',
        ];
        $cursor = ($state->cursor_minute?->copy() ?? $target->copy()->subMinute())->startOfMinute();

        $wallet = $this->wallets->findOrCreate((int) $server->owner_id);

        if ($wallet->isFrozen() && $state->status !== 'frozen') {
            if (! $dryRun) {
                $this->states->markFrozen($state);
                $this->suspension->suspendFrozen($server, $state);
                $this->states->recordGap('server', $server, $cursor->copy()->addMinute(), $target, 'frozen', [], 'frozen:' . $server->id);
                $state->forceFill(['cursor_minute' => $target])->save();
            }

            return ['status' => 'suppressed', 'reason' => 'frozen'];
        }

        // Manual, frozen and deleted states are cost-free; advance the cursor with a gap.
        if (in_array($state->status, ['manually_suspended', 'frozen'], true)) {
            if (! $dryRun) {
                $this->states->recordGap('server', $server, $cursor->copy()->addMinute(), $target, $state->status === 'frozen' ? 'frozen' : 'manual_pause', [], 'state:' . $server->id . ':' . $state->status);
                $state->forceFill(['cursor_minute' => $target, 'last_state' => $observed['state'], 'last_state_at' => now('UTC')])->save();
            }

            return ['status' => 'suppressed', 'reason' => $state->status];
        }

        if ($reason = $this->states->exclusionReason($server)) {
            if (! $dryRun) {
                $this->states->recordGap('server', $server, $cursor->copy()->addMinute(), $target, 'excluded', ['reason' => $reason], 'excluded:' . $server->id);
                $state->forceFill(['cursor_minute' => $target])->save();
            }

            return ['status' => 'suppressed', 'reason' => 'excluded'];
        }

        if ($maintenance = $this->states->maintenanceReason($server, $target)) {
            if (! $dryRun) {
                $this->states->recordGap('server', $server, $cursor->copy()->addMinute(), $target, 'maintenance', ['reason' => $maintenance], 'maintenance:' . $server->id);
                $state->forceFill(['cursor_minute' => $target])->save();
            }

            return ['status' => 'suppressed', 'reason' => 'maintenance'];
        }

        $from = $cursor->copy()->addMinute();
        if ($from->gt($target)) {
            return ['status' => 'up_to_date'];
        }

        $cap = max(1, $this->settings->int('billing.catch_up_minutes', 1440));
        $to = $from->copy()->addMinutes($cap - 1);
        if ($to->gt($target)) {
            $to = $target->copy();
        }

        $diskOnly = $state->status === 'payment_suspended'
            || in_array($server->status, [
                ServerState::Installing,
                ServerState::InstallFailed,
                ServerState::ReinstallFailed,
                ServerState::RestoringBackup,
            ], true);

        $existing = BillingCharge::query()
            ->where('server_id', (int) $server->id)
            ->whereBetween('minute_at', [$from, $to])
            ->get()
            ->keyBy(fn (BillingCharge $charge): string => $charge->minute_at->toDateTimeString());

        $residual = (string) ($state->rounding_residual_micros ?? '0');
        $plans = [];
        $missing = [];
        $minute = $from->copy();

        while ($minute->lte($to)) {
            $key = $minute->toDateTimeString();

            if ($existing->has($key)) {
                $minute->addMinute();
                continue;
            }

            $result = $this->usage->minute($server, $minute, $state->status, $diskOnly);
            /** @var array<string, mixed> $aggregate */
            $aggregate = $result['aggregate'];
            /** @var array<string, mixed> $quote */
            $quote = $result['quote'];

            if (! ($aggregate['has_data'] ?? false)) {
                $missing[] = $minute->copy();
                $minute->addMinute();
                continue;
            }

            $allocation = $this->pricing->allocate($quote['exact_micros'], $residual);
            $residual = $allocation['residual'];

            $plans[] = [
                'server_id' => (int) $server->id,
                'server_uuid' => $server->uuid,
                'owner_id' => (int) $server->owner_id,
                'node_id' => (int) $server->node_id,
                'minute_at' => $minute->copy(),
                'container_state' => (string) ($aggregate['dominant_state'] ?? 'unknown'),
                'usage_basis' => 'actual',
                'memory_mib' => (int) $quote['memory_mib'],
                'cpu_percent' => (int) $quote['cpu_percent'],
                'cpu_milli_percent' => (int) $quote['cpu_milli_percent'],
                'memory_bytes' => (int) $quote['memory_bytes'],
                'disk_bytes' => (int) $quote['disk_bytes'],
                'disk_mib' => (int) $quote['disk_mib'],
                'cpu_seconds' => (int) $quote['cpu_seconds'],
                'memory_seconds' => (int) $quote['memory_seconds'],
                'disk_seconds' => (int) $quote['disk_seconds'],
                'billed_seconds' => (int) $quote['covered_seconds'],
                'sample_count' => (int) $quote['sample_count'],
                'tariff_id' => $quote['tariff_id'],
                'price_version_id' => $quote['price_version_id'],
                'memory_price_micros' => (int) $quote['memory_price_micros'],
                'cpu_price_micros' => (int) $quote['cpu_price_micros'],
                'disk_price_micros' => (int) $quote['disk_price_micros'],
                'memory_price_pico' => (int) ($quote['memory_price_pico'] ?? 0),
                'cpu_price_pico' => (int) ($quote['cpu_price_pico'] ?? 0),
                'disk_price_pico' => (int) ($quote['disk_price_pico'] ?? 0),
                'memory_charge_micros' => $allocation['memory'],
                'cpu_charge_micros' => $allocation['cpu'],
                'disk_charge_micros' => $allocation['disk'],
                'total_micros' => $allocation['total'],
                'claim_micros' => 0,
                'assumed_running' => false,
                'suppressed_reason' => $diskOnly ? 'disk_only' : null,
                'created_at' => now('UTC'),
            ];

            $minute->addMinute();
        }

        $available = $dryRun ? PHP_INT_MAX : $this->availableFor((int) $server->owner_id);
        $paid = [];
        $paidTotal = 0;
        $shortfall = false;

        foreach ($plans as $charge) {
            if (! $dryRun && $paidTotal + $charge['total_micros'] > $available) {
                $shortfall = true;
                break;
            }

            $paid[] = $charge;
            $paidTotal += $charge['total_micros'];
        }

        if ($plans === []) {
            $shortfall = false;
        } elseif ($paid === [] && ! $dryRun) {
            $shortfall = true;
        }

        $unpaid = $shortfall ? array_slice($plans, count($paid)) : [];
        $unpaidTotal = array_sum(array_column($unpaid, 'total_micros'));
        $lastPaid = $paid === [] ? $cursor : end($paid)['minute_at'];

        if ($dryRun) {
            return [
                'status' => $plans === [] ? 'no_usage' : 'planned',
                'minutes' => count($paid),
                'missing' => count($missing),
                'total_micros' => $paidTotal,
                'shortfall' => $shortfall,
            ];
        }

        DB::transaction(function () use ($server, $state, $paid, $unpaid, $paidTotal, $unpaidTotal, $lastPaid, $missing, $to, $target, $observed, $residual, $shortfall): void {
            $createCharge = function (array $charge) use ($server): void {
                try {
                    BillingCharge::create($charge);
                } catch (QueryException $exception) {
                    if ((string) $exception->getCode() === '23000') {
                        throw new AlreadyBilledException('Billing window already charged for server ' . $server->id);
                    }

                    throw $exception;
                }
            };

            foreach ($paid as $charge) {
                $createCharge($charge);
            }

            foreach ($unpaid as $charge) {
                $charge['claim_micros'] = (int) $charge['total_micros'];
                $charge['suppressed_reason'] = 'shortfall';
                $createCharge($charge);
            }

            $missingRanges = [];
            foreach ($missing as $minute) {
                $lastIndex = count($missingRanges) - 1;

                if ($lastIndex >= 0 && $missingRanges[$lastIndex]['to']->copy()->addMinute()->equalTo($minute)) {
                    $missingRanges[$lastIndex]['to'] = $minute->copy();
                    $missingRanges[$lastIndex]['minutes']++;
                } else {
                    $missingRanges[] = ['from' => $minute->copy(), 'to' => $minute->copy(), 'minutes' => 1];
                }
            }

            foreach ($missingRanges as $range) {
                $this->states->recordGap(
                    'server',
                    $server,
                    $range['from'],
                    $range['to'],
                    'no_usage_data',
                    ['sample_count' => 0, 'minutes' => $range['minutes']],
                    'no_usage:' . $server->id . ':' . $range['from']->timestamp . ':' . $range['to']->timestamp
                );
            }

            if ($shortfall && $unpaidTotal > 0) {
                Claim::create([
                    'user_id' => (int) $server->owner_id,
                    'amount_micros' => $unpaidTotal,
                    'remaining_micros' => $unpaidTotal,
                    'source_type' => 'billing_shortfall',
                    'source_id' => (int) $server->id,
                    'reason' => 'Unpaid coin billing ending ' . $to->format('Y-m-d H:i'),
                    'created_at' => now('UTC'),
                ]);
            }

            $txId = null;

            if ($paidTotal > 0) {
                $firstPaid = $paid[0]['minute_at'];
                $tx = $this->ledger->debit(
                    (int) $server->owner_id,
                    $paidTotal,
                    'billing',
                    'billing:' . $server->id . ':' . $firstPaid->timestamp . ':' . $lastPaid->timestamp,
                    [
                        'server_id' => (int) $server->id,
                        'server_uuid' => $server->uuid,
                        'actor_kind' => 'scheduler',
                        'meta' => ['server_id' => (int) $server->id, 'minutes' => count($paid)],
                    ]
                );
                $txId = $tx->id;

                BillingCharge::query()
                    ->where('server_id', $server->id)
                    ->whereIn('minute_at', array_map(fn (array $charge) => $charge['minute_at']->toDateTimeString(), $paid))
                    ->update(['ledger_tx_id' => $txId]);
            }

            $state->forceFill([
                'cursor_minute' => $to,
                'last_billed_at' => now('UTC'),
                'last_charge_micros' => $paidTotal,
                'rounding_residual_micros' => $residual,
                'last_state' => $observed['state'] ?? 'unknown',
                'last_state_at' => now('UTC'),
            ])->save();
        }, 3);

        if ($shortfall) {
            $this->handleShortfall($server, $state, $target, $unpaidTotal);
        }

        if ($to->lt($target)) {
            // The cap tail is explicitly exempt; all observed minutes up to $to are either paid or claimed.
            $this->states->recordGap('server', $server, $to->copy()->addMinute(), $target, 'downtime_catchup', ['cap_minutes' => $cap], 'cap:' . $server->id);
            $state->forceFill(['cursor_minute' => $target])->save();
        }

        if ($plans === []) {
            return [
                'status' => 'no_usage',
                'minutes' => 0,
                'missing' => count($missing),
                'total_micros' => 0,
                'shortfall' => false,
            ];
        }

        return [
            'status' => 'charged',
            'minutes' => count($paid),
            'missing' => count($missing),
            'total_micros' => $paidTotal,
            'shortfall' => $shortfall,
        ];
    }

    private function availableFor(int $userId): int
    {
        try {
            $this->ledger->expireDueBonus($userId);
        } catch (\Throwable $exception) {
            report($exception);
        }

        return $this->ledger->balances($userId)['available'];
    }

    private function handleShortfall(Server $server, BillingState $state, CarbonInterface $target, int $claimMicros = 0): void
    {
        $graceMinutes = max(0, $this->settings->int('billing.grace_minutes', 0));
        $graceUntil = $state->grace_until;

        if ($graceMinutes > 0 && ($graceUntil === null || $graceUntil->isFuture())) {
            $state->forceFill([
                'grace_until' => $graceUntil ?? now('UTC')->addMinutes($graceMinutes),
                'suspended_reason' => 'Insufficient funds (grace active)',
            ])->save();

            return;
        }

        $deleteMinutes = max(0, $this->settings->int('billing.auto_delete_minutes', 0));
        $suspensionStart = $state->suspended_at?->copy() ?? now('UTC');
        $deleteAt = $deleteMinutes > 0 ? $suspensionStart->addMinutes($deleteMinutes) : null;

        $this->states->markPaymentSuspended($state, null, $deleteAt, 'Insufficient funds');
        $this->suspension->suspendForPayment($server, $state, 'Insufficient funds');

        $this->notifications->toUser(
            $server->owner_id,
            'payment_suspended',
            'Server payment suspended',
            'Your server "' . $server->name . '" was suspended because the next coin charge could not be paid. Unpaid usage is recorded as a claim' . ($claimMicros > 0 ? ' (' . \CoinSystem\Support\Micros::format($claimMicros) . ')' : '') . '. The server stays suspended until you or an admin unlock it after a top-up.',
            'payment_suspended:' . $server->id . ':' . $target->toDateString()
        );

        $this->notifications->toAdmins(
            'billing_failed',
            'Billing charge failed',
            'Server ' . $server->id . ' (' . $server->name . ') was payment-suspended due to insufficient funds.',
            'billing_failed:' . $server->id . ':' . $target->toDateString()
        );
    }

    private function touchHeartbeat(bool $started, bool $dryRun, bool $ok = false): void
    {
        if ($dryRun) {
            return;
        }

        try {
            $data = ['updated_at' => now('UTC')];
            if ($started) {
                $data['last_billing_run_at'] = now('UTC');
            }
            if ($ok) {
                $data['last_billing_ok_at'] = now('UTC');
            }

            DB::table('coin_plugin_state')->where('id', 1)->update($data);
        } catch (\Throwable $exception) {
            report($exception);
        }
    }
}
