<?php

namespace CoinSystem\Services\Signup;

use App\Models\User;
use CoinSystem\Models\SignupGrant;
use CoinSystem\Services\Ledger\LedgerService;
use CoinSystem\Services\Ledger\WalletService;
use CoinSystem\Services\Notifications\NotificationService;
use CoinSystem\Services\Settings\SettingsRepository;

class SignupGrantService
{
    public function __construct(
        private readonly WalletService $wallets,
        private readonly LedgerService $ledger,
        private readonly SettingsRepository $settings,
        private readonly NotificationService $notifications,
    ) {}

    public function handleUserCreated(User $user): void
    {
        $this->wallets->findOrCreate((int) $user->id);

        if (! $this->settings->bool('signup.enabled', true)) {
            return;
        }

        $amount = $this->settings->int('signup.amount_micros', 0);

        if ($amount <= 0) {
            return;
        }

        $grant = SignupGrant::query()->firstOrCreate(
            ['user_id' => (int) $user->id],
            ['amount_micros' => $amount, 'granted_at' => now('UTC'), 'created_at' => now('UTC')]
        );

        if (! $grant->wasRecentlyCreated) {
            return;
        }

        try {
            $tx = $this->ledger->credit(
                (int) $user->id,
                $amount,
                'signup',
                'signup:' . $user->id,
                [
                    'actor_kind' => 'system',
                    'meta' => ['signup_grant_id' => (int) $grant->id],
                ]
            );

            $grant->forceFill(['ledger_tx_id' => $tx->id])->save();

            $this->notifications->toUser(
                $user->id,
                'signup_credit',
                'Signup credit received',
                'You received ' . \CoinSystem\Support\Micros::format($amount) . ' coins as signup credit.',
                'signup_credit:' . $user->id
            );
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    public function backfillWalletsOnly(): int
    {
        return $this->wallets->backfillWallets();
    }
}
