<?php

namespace CoinSystem\Console\Commands;

use Carbon\CarbonImmutable;
use CoinSystem\Services\Audit\AuditLogger;
use CoinSystem\Services\Ledger\LedgerService;
use CoinSystem\Services\Notifications\NotificationService;
use CoinSystem\Support\Micros;
use CoinSystem\Support\UserLookup;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class BonusGrantCommand extends Command
{
    protected $signature = 'coin:bonus:grant {user : id, username or email} {amount : coins} {--expires-at= : ISO date/time} {--reason= : Mandatory reason}';

    protected $description = 'Grant a bonus lot with an optional expiry.';

    public function handle(LedgerService $ledger, AuditLogger $audit, NotificationService $notifications): int
    {
        $reason = trim((string) $this->option('reason'));
        if ($reason === '') {
            $this->error('A mandatory --reason is required.');

            return self::FAILURE;
        }

        $user = UserLookup::find((string) $this->argument('user'));
        if (! $user) {
            $this->error('User not found.');

            return self::FAILURE;
        }

        try {
            $amount = abs(Micros::parse((string) $this->argument('amount')));
        } catch (\Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        if ($amount <= 0) {
            $this->error('Amount must be greater than zero.');

            return self::FAILURE;
        }

        $expiresAt = $this->option('expires-at')
            ? CarbonImmutable::parse((string) $this->option('expires-at'), 'UTC')
            : null;

        if ($expiresAt !== null && $expiresAt->isPast()) {
            $this->error('Expiry must be in the future.');

            return self::FAILURE;
        }

        $tx = $ledger->grantBonus(
            (int) $user->id,
            $amount,
            'admin_bonus:' . Str::uuid(),
            $expiresAt,
            'admin',
            $reason,
            ['actor_id' => auth()->id(), 'actor_kind' => 'admin']
        );

        $audit->log(
            'wallet.bonus_grant',
            'coin_wallet',
            (int) $user->id,
            [],
            ['amount' => $amount, 'expires_at' => $expiresAt?->toIso8601String(), 'tx_id' => $tx->id],
            $reason,
            auth()->id(),
            'admin'
        );

        $notifications->toUser(
            $user->id,
            'bonus_granted',
            'Bonus coins received',
            Micros::format($amount) . ' Bonus coins were credited to your wallet' . ($expiresAt ? ' (expires ' . $expiresAt->toDayDateTimeString() . ')' : '') . '.',
            'bonus_granted:' . $tx->id
        );

        $this->info('Granted ' . Micros::format($amount) . ' bonus coins to ' . $user->username . '.');

        return self::SUCCESS;
    }
}
