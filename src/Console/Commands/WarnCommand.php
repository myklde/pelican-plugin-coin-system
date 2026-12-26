<?php

namespace CoinSystem\Console\Commands;

use App\Models\Server;
use CoinSystem\Models\BillingState;
use CoinSystem\Models\BonusGrant;
use CoinSystem\Services\Billing\UsageService;
use CoinSystem\Services\Ledger\LedgerService;
use CoinSystem\Services\Notifications\NotificationService;
use CoinSystem\Services\Settings\SettingsRepository;
use CoinSystem\Support\Micros;
use Illuminate\Console\Command;

class WarnCommand extends Command
{
    protected $signature = 'coin:warn';

    protected $description = 'Send deduped low-balance and pre-deletion warnings.';

    public function handle(
        UsageService $usageService,
        LedgerService $ledger,
        NotificationService $notifications,
        SettingsRepository $settings,
    ): int {
        if (! $settings->bool('billing.enabled', false)) {
            $this->info('Billing is disabled; no warnings were sent.');

            return self::SUCCESS;
        }

        $warningMinutes = max(1, $settings->int('billing.warning_minutes', 1440));
        $preSuspendMinutes = max(1, $settings->int('billing.pre_suspend_minutes', 60));
        $sent = 0;

        BillingState::query()
            ->whereIn('status', ['active', 'payment_suspended'])
            ->whereNotNull('server_id')
            ->chunkById(200, function ($states) use ($usageService, $ledger, $notifications, $warningMinutes, $preSuspendMinutes, &$sent): void {
                foreach ($states as $state) {
                    $server = Server::query()->find($state->server_id);

                    if (! $server) {
                        continue;
                    }

                    if ($state->status === 'payment_suspended') {
                        if ($state->scheduled_delete_at && $state->scheduled_delete_at->lte(now('UTC')->addDay())) {
                            $sent += (int) $notifications->toUser(
                                $server->owner_id,
                                'deletion_warning',
                                'Server deletion approaching',
                                'Your server "' . $server->name . '" will be deleted on ' . $state->scheduled_delete_at->toDayDateTimeString() . ' unless the outstanding balance is settled.',
                                'deletion_warning:' . $server->id . ':' . $state->scheduled_delete_at->toDateString()
                            );
                        }
                        continue;
                    }

                    $usage = $usageService->latest($server, null, $state->status);
                    $hourly = is_array($usage) && ($usage['available'] ?? false) ? (int) ($usage['hourly'] ?? 0) : 0;
                    if ($hourly <= 0) {
                        continue;
                    }

                    $balance = $ledger->balances((int) $server->owner_id)['available'];
                    $runwayMinutes = ($balance / max(1, $hourly)) * 60;

                    if ($runwayMinutes <= $preSuspendMinutes) {
                        $sent += (int) $notifications->toUser(
                            $server->owner_id,
                            'warning_pre_suspend',
                            'Coin balance nearly exhausted',
                            'Your balance (' . Micros::format($balance) . ') covers less than ' . $preSuspendMinutes . ' minute(s) for "' . $server->name . '". Top up to avoid a payment suspension.',
                            'warning_pre:' . $server->id . ':' . now('UTC')->toDateString()
                        );
                    } elseif ($runwayMinutes <= $warningMinutes) {
                        $sent += (int) $notifications->toUser(
                            $server->owner_id,
                            'warning_low',
                            'Low coin balance',
                            'Your balance (' . Micros::format($balance) . ') covers about ' . number_format($runwayMinutes, 1) . ' minute(s) for "' . $server->name . '".',
                            'warning_low:' . $server->id . ':' . now('UTC')->toDateString()
                        );
                    }
                }
            });

        BonusGrant::query()
            ->where('remaining_micros', '>', 0)
            ->whereNotNull('expires_at')
            ->whereBetween('expires_at', [now('UTC'), now('UTC')->addDays(3)])
            ->chunkById(200, function ($grants) use ($notifications, &$sent): void {
                foreach ($grants as $grant) {
                    $sent += (int) $notifications->toUser(
                        $grant->user_id,
                        'bonus_expiring',
                        'Bonus coins are expiring soon',
                        Micros::format((int) $grant->remaining_micros) . ' bonus coins expire on ' . $grant->expires_at->toDayDateTimeString() . '.',
                        'bonus_expiring:' . $grant->id . ':' . $grant->expires_at->toDateString()
                    );
                }
            });

        $this->info('Sent ' . $sent . ' warning(s).');

        return self::SUCCESS;
    }
}
