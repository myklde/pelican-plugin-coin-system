<?php

namespace CoinSystem\Services\Topups;

use App\Models\User;
use CoinSystem\Jobs\SendDiscordTopupNotification;
use CoinSystem\Jobs\UpdateDiscordTopupNotification;
use CoinSystem\Models\Claim;
use CoinSystem\Models\TopupRequest;
use CoinSystem\Services\Ledger\LedgerService;
use CoinSystem\Services\Notifications\NotificationService;
use CoinSystem\Services\Settings\SettingsRepository;
use CoinSystem\Support\Micros;
use CoinSystem\Support\Permissions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class TopupService
{
    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly LedgerService $ledger,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * Create a manual coin top-up request. No payment credentials are accepted
     * or stored; the optional message is free-form payment arrangement text.
     */
    public function create(User $user, int $requestedCoinsMicros, ?string $message = null): TopupRequest
    {
        if (! Permissions::canUseSelfService($user, Permissions::TOPUP_CREATE)) {
            throw new \RuntimeException('You do not have permission to create top-up requests.');
        }

        if ($requestedCoinsMicros <= 0) {
            throw new \RuntimeException('Requested coin amount must be positive.');
        }

        $message = trim((string) $message);

        if (mb_strlen($message) > 2000) {
            throw new \RuntimeException('The message must not exceed 2000 characters.');
        }

        $message = str_replace("\0", '', $message);
        $message = $message !== '' ? $message : null;

        $rateKey = 'coin.topup.create:' . $user->id;
        $attempts = (int) Cache::get($rateKey, 0);

        if ($attempts >= 5) {
            throw new \RuntimeException('Too many top-up requests. Try again later.');
        }

        Cache::put($rateKey, $attempts + 1, now()->addMinutes(10));

        $request = TopupRequest::query()->forceCreate([
            'user_id' => (int) $user->id,
            'amount_eur_cents' => 0,
            'rate_micros_per_eur_cent' => 0,
            'coins_micros' => $requestedCoinsMicros,
            'requested_coins_micros' => $requestedCoinsMicros,
            'credited_coins_micros' => null,
            'method' => 'manual',
            'reference' => null,
            'note' => $message,
            'status' => 'pending',
            'quote_expires_at' => null,
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        try {
            SendDiscordTopupNotification::dispatch((int) $request->id);
        } catch (\Throwable $exception) {
            Log::warning('Discord top-up notification could not be queued.', [
                'request_id' => (int) $request->id,
                'error' => class_basename($exception),
            ]);
        }

        return $request;
    }

    public function cancel(User $user, int $requestId): TopupRequest
    {
        if (! Permissions::canUseSelfService($user, Permissions::TOPUP_VIEW_OWN)) {
            throw new \RuntimeException('You do not have permission to manage your top-up requests.');
        }

        $cancelled = DB::transaction(function () use ($user, $requestId): TopupRequest {
            $request = TopupRequest::query()
                ->where('user_id', $user->id)
                ->where('id', $requestId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($request->status !== 'pending') {
                throw new \RuntimeException('Only pending requests can be cancelled.');
            }

            $request->forceFill([
                'status' => 'cancelled',
                'updated_at' => now('UTC'),
            ])->save();

            return $request;
        }, 3);

        $this->dispatchDiscordStatus($cancelled);

        return $cancelled;
    }

    /**
     * Approve a pending request and credit the wallet exactly once.
     *
     * The administrator confirms or determines the credited coin quantity. If
     * no explicit amount is supplied, the requested amount is credited.
     * Administrators may approve their own requests; the regular approval
     * permission is still required.
     */
    public function approve(TopupRequest $request, User $admin, ?string $note = null, ?int $coinsMicros = null): TopupRequest
    {
        if (! Permissions::allows($admin, Permissions::TOPUP_APPROVE)) {
            throw new \RuntimeException('You do not have permission to approve top-up requests.');
        }

        $note = trim((string) $note);
        $note = $note !== '' ? $note : null;

        $approved = DB::transaction(function () use ($request, $admin, $note, $coinsMicros): TopupRequest {
            $locked = TopupRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'pending') {
                throw new \RuntimeException('Request is no longer pending.');
            }

            $amount = $coinsMicros ?? $locked->requestedMicros();

            if ($amount <= 0) {
                throw new \RuntimeException('The credited coin amount must be positive.');
            }

            $tx = $this->ledger->credit(
                (int) $locked->user_id,
                $amount,
                'topup',
                'topup:' . $locked->id,
                [
                    'actor_id' => (int) $admin->id,
                    'actor_kind' => 'admin',
                    'meta' => [
                        'request_id' => (int) $locked->id,
                        'requested_coins_micros' => $locked->requestedMicros(),
                        'credited_coins_micros' => $amount,
                    ],
                ]
            );

            $locked->forceFill([
                'status' => 'approved',
                'credited_coins_micros' => $amount,
                'reviewed_by' => (int) $admin->id,
                'reviewed_at' => now('UTC'),
                'review_note' => $note,
                'ledger_tx_id' => $tx->id,
                'updated_at' => now('UTC'),
            ])->save();

            return $locked;
        }, 3);

        $this->notifications->toUser(
            $approved->user_id,
            'topup_approved',
            'Top-up approved',
            Micros::format((int) ($approved->creditedMicros() ?? $approved->requestedMicros())) . ' coins were credited to your wallet.',
            'topup_approved:' . $approved->id
        );

        $this->dispatchDiscordStatus($approved);

        return $approved;
    }

    public function reject(TopupRequest $request, User $admin, ?string $reason = null): TopupRequest
    {
        if (! Permissions::allows($admin, Permissions::TOPUP_REJECT)) {
            throw new \RuntimeException('You do not have permission to reject top-up requests.');
        }

        $reason = trim((string) $reason);
        $reason = $reason !== '' ? $reason : null;

        $rejected = DB::transaction(function () use ($request, $admin, $reason): TopupRequest {
            $locked = TopupRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'pending') {
                throw new \RuntimeException('Request is no longer pending.');
            }

            $locked->forceFill([
                'status' => 'rejected',
                'reviewed_by' => (int) $admin->id,
                'reviewed_at' => now('UTC'),
                'review_note' => $reason,
                'updated_at' => now('UTC'),
            ])->save();

            return $locked;
        }, 3);

        $this->notifications->toUser(
            $rejected->user_id,
            'topup_rejected',
            'Top-up rejected',
            'Your top-up request was rejected' . ($reason !== null ? ': ' . $reason : '.'),
            'topup_rejected:' . $rejected->id
        );

        $this->dispatchDiscordStatus($rejected);

        return $rejected;
    }

    public function reverse(TopupRequest $request, User $admin, string $reason): TopupRequest
    {
        if (! Permissions::allows($admin, Permissions::TOPUP_REVERSE)) {
            throw new \RuntimeException('You do not have permission to reverse top-up requests.');
        }

        $this->guardSelfReview($request, $admin, 'reverse');

        $reason = trim($reason);

        if ($reason === '') {
            throw new \RuntimeException('A reason is required to reverse a top-up.');
        }

        $reversed = DB::transaction(function () use ($request, $admin, $reason): TopupRequest {
            $locked = TopupRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'approved') {
                throw new \RuntimeException('Only approved top-ups can be reversed.');
            }

            $credited = (int) ($locked->creditedMicros() ?? $locked->requestedMicros());
            $balance = $this->ledger->balances((int) $locked->user_id)['available'];
            $debit = min($credited, $balance);
            $reversalId = null;

            if ($debit > 0) {
                $tx = $this->ledger->debit(
                    (int) $locked->user_id,
                    $debit,
                    'topup_reversal',
                    'topup_reversal:' . $locked->id,
                    [
                        'actor_id' => (int) $admin->id,
                        'actor_kind' => 'admin',
                        'meta' => ['request_id' => (int) $locked->id, 'reason' => $reason],
                    ]
                );
                $reversalId = $tx->id;
            }

            $uncovered = $credited - $debit;

            if ($uncovered > 0) {
                Claim::query()->firstOrCreate(
                    ['user_id' => (int) $locked->user_id, 'source_type' => 'topup_reversal', 'source_id' => (int) $locked->id],
                    ['amount_micros' => $uncovered, 'remaining_micros' => $uncovered, 'reason' => $reason, 'created_at' => now('UTC')]
                );
            }

            $locked->forceFill([
                'status' => 'reversed',
                'reviewed_by' => (int) $admin->id,
                'reviewed_at' => now('UTC'),
                'review_note' => $reason,
                'reversal_tx_id' => $reversalId,
                'updated_at' => now('UTC'),
            ])->save();

            return $locked;
        }, 3);

        $this->notifications->toUser(
            $reversed->user_id,
            'topup_reversed',
            'Top-up reversed',
            'Your top-up was reversed: ' . $reason,
            'topup_reversed:' . $reversed->id
        );

        $this->dispatchDiscordStatus($reversed);

        return $reversed;
    }

    public function requestedMicros(TopupRequest $request): int
    {
        return $request->requestedMicros();
    }

    public function creditedMicros(TopupRequest $request): ?int
    {
        return $request->creditedMicros();
    }

    public function formatCoins(int $micros): string
    {
        $decimals = $this->settings->int('currency.decimals', 2);
        $symbol = (string) $this->settings->get('currency.symbol', '🪙');

        return Micros::format($micros, $decimals) . ' ' . $symbol;
    }

    public function methodLabel(?string $key): string
    {
        return match ((string) $key) {
            '', 'manual' => 'Manual',
            'bank_transfer' => 'Bank transfer',
            'other' => 'Other',
            default => 'Legacy request',
        };
    }

    public function supportUrl(): string
    {
        return trim((string) $this->settings->get('topup.discord_url', ''));
    }

    private function guardSelfReview(TopupRequest $request, User $admin, string $action): void
    {
        if ((int) $request->user_id === (int) $admin->id) {
            throw new \RuntimeException(sprintf('You cannot %s your own top-up request.', $action));
        }
    }

    private function dispatchDiscordStatus(TopupRequest $request): void
    {
        try {
            UpdateDiscordTopupNotification::dispatch((int) $request->id);
        } catch (\Throwable $exception) {
            Log::warning('Discord status update could not be queued.', [
                'request_id' => (int) $request->id,
                'status' => $request->status,
                'error' => class_basename($exception),
            ]);
        }
    }
}
