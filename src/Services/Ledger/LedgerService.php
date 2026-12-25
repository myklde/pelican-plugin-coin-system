<?php

namespace CoinSystem\Services\Ledger;

use App\Models\User;
use CoinSystem\Models\BonusGrant;
use CoinSystem\Models\BonusUsage;
use CoinSystem\Models\Claim;
use CoinSystem\Models\LedgerEntry;
use CoinSystem\Models\LedgerTransaction;
use CoinSystem\Models\Wallet;
use CoinSystem\Services\Audit\AuditLogger;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class LedgerService
{
    public function __construct(
        private readonly WalletService $wallets,
        private readonly BonusService $bonus,
        private readonly AuditLogger $audit,
    ) {}

    /** @return array{regular:int,bonus:int,total:int,available:int} */
    public function balances(int $userId): array
    {
        $wallet = $this->wallets->findOrCreate($userId);
        $bonusAvailable = min((int) $wallet->bonus_micros, $this->bonus->availableBonus($userId, now('UTC')));

        return [
            'regular' => (int) $wallet->regular_micros,
            'bonus' => $bonusAvailable,
            'total' => (int) $wallet->regular_micros + $bonusAvailable,
            'available' => (int) $wallet->regular_micros + $bonusAvailable,
        ];
    }

    public function credit(
        int $userId,
        int $amount,
        string $type,
        string $idempotencyKey,
        array $options = [],
    ): LedgerTransaction {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Credit amount must be positive.');
        }

        $transaction = DB::transaction(function () use ($userId, $amount, $type, $idempotencyKey, $options): LedgerTransaction {
            if ($existing = LedgerTransaction::query()->where('idempotency_key', $idempotencyKey)->first()) {
                return $existing;
            }

            $wallet = $this->wallets->findOrCreate($userId, true);
            $user = User::query()->find($userId);

            $tx = $this->createHeader([
                'type' => $type,
                'user_id' => $userId,
                'user_uuid' => $user?->uuid,
                'username' => $user?->username,
                'server_id' => $options['server_id'] ?? null,
                'server_uuid' => $options['server_uuid'] ?? null,
                'amount_micros' => $amount,
                'regular_delta' => $amount,
                'bonus_delta' => 0,
                'meta' => $options['meta'] ?? null,
                'actor_id' => $options['actor_id'] ?? null,
                'actor_kind' => $options['actor_kind'] ?? 'system',
                'idempotency_key' => $idempotencyKey,
                'created_at' => now('UTC'),
            ]);

            if ($tx->wasRecentlyCreated === false) {
                return $tx;
            }

            $balanceAfter = (int) $wallet->regular_micros + $amount;

            LedgerEntry::create([
                'tx_id' => $tx->id,
                'user_id' => $userId,
                'user_uuid' => $user?->uuid,
                'wallet_id' => $wallet->id,
                'account' => 'regular',
                'amount_micros' => $amount,
                'balance_after_micros' => $balanceAfter,
                'server_id' => $options['server_id'] ?? null,
                'created_at' => now('UTC'),
            ]);

            $wallet->forceFill([
                'regular_micros' => $balanceAfter,
                'version' => (int) $wallet->version + 1,
                'last_activity_at' => now('UTC'),
            ])->save();

            if ($options['settle_claims'] ?? true) {
                $this->settleClaims($wallet, $amount, $options);
            }

            return $tx;
        }, 3);

        $this->scheduleAutoUnlock($userId);

        return $transaction;
    }

    public function grantBonus(
        int $userId,
        int $amount,
        string $idempotencyKey,
        ?CarbonInterface $expiresAt = null,
        string $source = 'admin',
        ?string $reason = null,
        array $options = [],
    ): LedgerTransaction {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Bonus amount must be positive.');
        }

        $transaction = DB::transaction(function () use ($userId, $amount, $idempotencyKey, $expiresAt, $source, $reason, $options): LedgerTransaction {
            if ($existing = LedgerTransaction::query()->where('idempotency_key', $idempotencyKey)->first()) {
                return $existing;
            }

            $wallet = $this->wallets->findOrCreate($userId, true);
            $user = User::query()->find($userId);

            $tx = $this->createHeader([
                'type' => 'bonus_grant',
                'user_id' => $userId,
                'user_uuid' => $user?->uuid,
                'username' => $user?->username,
                'amount_micros' => $amount,
                'regular_delta' => 0,
                'bonus_delta' => $amount,
                'meta' => array_merge($options['meta'] ?? [], ['expires_at' => $expiresAt?->toIso8601String(), 'reason' => $reason]),
                'actor_id' => $options['actor_id'] ?? null,
                'actor_kind' => $options['actor_kind'] ?? 'admin',
                'idempotency_key' => $idempotencyKey,
            ]);

            if ($tx->wasRecentlyCreated === false) {
                return $tx;
            }

            $grant = BonusGrant::create([
                'user_id' => $userId,
                'amount_micros' => $amount,
                'remaining_micros' => $amount,
                'expires_at' => $expiresAt,
                'source' => $source,
                'reason' => $reason,
                'created_by' => $options['actor_id'] ?? null,
            ]);

            $balanceAfter = (int) $wallet->bonus_micros + $amount;

            LedgerEntry::create([
                'tx_id' => $tx->id,
                'user_id' => $userId,
                'user_uuid' => $user?->uuid,
                'wallet_id' => $wallet->id,
                'account' => 'bonus',
                'amount_micros' => $amount,
                'balance_after_micros' => $balanceAfter,
                'bonus_grant_id' => $grant->id,
                'created_at' => now('UTC'),
            ]);

            $wallet->forceFill([
                'bonus_micros' => $balanceAfter,
                'version' => (int) $wallet->version + 1,
                'last_activity_at' => now('UTC'),
            ])->save();

            return $tx;
        }, 3);

        $this->scheduleAutoUnlock($userId);

        return $transaction;
    }

    public function debit(
        int $userId,
        int $amount,
        string $type,
        string $idempotencyKey,
        array $options = [],
    ): LedgerTransaction {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Debit amount must be positive.');
        }

        return DB::transaction(function () use ($userId, $amount, $type, $idempotencyKey, $options): LedgerTransaction {
            if ($existing = LedgerTransaction::query()->where('idempotency_key', $idempotencyKey)->first()) {
                return $existing;
            }

            $wallet = $this->wallets->findOrCreate($userId, true);
            $now = now('UTC');

            $this->expireBonusLots($wallet, $now);

            $plan = $this->bonus->planConsumption($userId, $amount, $now);
            $bonusLimit = max(0, (int) $wallet->bonus_micros);
            $limitedPlan = [];
            $bonusConsumed = 0;

            foreach ($plan as $allocation) {
                $take = min((int) $allocation['amount'], $bonusLimit - $bonusConsumed);

                if ($take <= 0) {
                    break;
                }

                $limitedPlan[] = ['grant' => $allocation['grant'], 'amount' => $take];
                $bonusConsumed += $take;
            }

            $plan = $limitedPlan;
            $regularConsumed = $amount - $bonusConsumed;

            if ((int) $wallet->regular_micros < $regularConsumed) {
                $available = (int) $wallet->regular_micros + min($bonusLimit, (int) $this->bonus->availableBonus($userId, $now));

                throw new InsufficientFundsException($available, $amount);
            }

            $user = User::query()->find($userId);

            $tx = $this->createHeader([
                'type' => $type,
                'user_id' => $userId,
                'user_uuid' => $user?->uuid,
                'username' => $user?->username,
                'server_id' => $options['server_id'] ?? null,
                'server_uuid' => $options['server_uuid'] ?? null,
                'amount_micros' => -$amount,
                'regular_delta' => -$regularConsumed,
                'bonus_delta' => -$bonusConsumed,
                'meta' => $options['meta'] ?? null,
                'actor_id' => $options['actor_id'] ?? null,
                'actor_kind' => $options['actor_kind'] ?? 'system',
                'idempotency_key' => $idempotencyKey,
            ]);

            if ($tx->wasRecentlyCreated === false) {
                return $tx;
            }

            $bonusBalance = (int) $wallet->bonus_micros;

            foreach ($plan as $allocation) {
                /** @var BonusGrant $grant */
                $grant = $allocation['grant'];
                $take = (int) $allocation['amount'];
                $bonusBalance -= $take;

                $entry = LedgerEntry::create([
                    'tx_id' => $tx->id,
                    'user_id' => $userId,
                    'user_uuid' => $user?->uuid,
                    'wallet_id' => $wallet->id,
                    'account' => 'bonus',
                    'amount_micros' => -$take,
                    'balance_after_micros' => max(0, $bonusBalance),
                    'server_id' => $options['server_id'] ?? null,
                    'bonus_grant_id' => $grant->id,
                    'created_at' => now('UTC'),
                ]);

                BonusUsage::create([
                    'grant_id' => $grant->id,
                    'ledger_entry_id' => $entry->id,
                    'amount_micros' => $take,
                    'created_at' => now('UTC'),
                ]);

                $grant->forceFill([
                    'remaining_micros' => (int) $grant->remaining_micros - $take,
                ])->save();
            }

            $regularBalance = (int) $wallet->regular_micros - $regularConsumed;

            if ($regularConsumed > 0) {
                LedgerEntry::create([
                    'tx_id' => $tx->id,
                    'user_id' => $userId,
                    'user_uuid' => $user?->uuid,
                    'wallet_id' => $wallet->id,
                    'account' => 'regular',
                    'amount_micros' => -$regularConsumed,
                    'balance_after_micros' => $regularBalance,
                    'server_id' => $options['server_id'] ?? null,
                    'created_at' => now('UTC'),
                ]);
            }

            $wallet->forceFill([
                'regular_micros' => $regularBalance,
                'bonus_micros' => max(0, $bonusBalance),
                'version' => (int) $wallet->version + 1,
                'last_activity_at' => now('UTC'),
            ])->save();

            return $tx;
        }, 3);
    }

    public function expireDueBonus(?int $userId = null): int
    {
        $query = Wallet::query()->orderBy('user_id');

        if ($userId !== null) {
            $query->where('user_id', $userId);
        }

        $expired = 0;

        $query->chunkById(200, function ($wallets) use (&$expired): void {
            foreach ($wallets as $wallet) {
                DB::transaction(function () use ($wallet, &$expired): void {
                    $locked = Wallet::query()->whereKey($wallet->id)->lockForUpdate()->first();

                    if ($locked) {
                        $expired += $this->expireBonusLots($locked, now('UTC'));
                    }
                }, 3);
            }
        });

        return $expired;
    }

    /** @return array{ok:bool, mismatches:array<int, array{user_id:int, regular:int, bonus:int, regular_ledger:int, bonus_ledger:int}>} */
    public function reconcile(?int $userId = null): array
    {
        $wallets = Wallet::query()->when($userId, fn ($query) => $query->where('user_id', $userId))->get();
        $mismatches = [];

        foreach ($wallets as $wallet) {
            $regular = (int) LedgerEntry::query()
                ->where('wallet_id', $wallet->id)
                ->where('account', 'regular')
                ->sum('amount_micros');
            $bonus = (int) LedgerEntry::query()
                ->where('wallet_id', $wallet->id)
                ->where('account', 'bonus')
                ->sum('amount_micros');

            if ($regular !== (int) $wallet->regular_micros || $bonus !== (int) $wallet->bonus_micros) {
                $mismatches[] = [
                    'user_id' => (int) $wallet->user_id,
                    'regular' => (int) $wallet->regular_micros,
                    'bonus' => (int) $wallet->bonus_micros,
                    'regular_ledger' => $regular,
                    'bonus_ledger' => $bonus,
                ];
            }
        }

        return ['ok' => $mismatches === [], 'mismatches' => $mismatches];
    }

    private function createHeader(array $data): LedgerTransaction
    {
        $data['created_at'] ??= now('UTC');

        try {
            return LedgerTransaction::create($data);
        } catch (QueryException $exception) {
            if ((string) $exception->getCode() !== '23000') {
                throw $exception;
            }

            return LedgerTransaction::query()
                ->where('idempotency_key', $data['idempotency_key'])
                ->firstOrFail();
        }
    }

    private function expireBonusLots(Wallet $wallet, CarbonInterface $now): int
    {
        $expired = 0;

        foreach ($this->bonus->dueGrants((int) $wallet->user_id, $now) as $grant) {
            $amount = (int) $grant->remaining_micros;

            if ($amount <= 0) {
                continue;
            }

            $key = 'bonus_expire:' . $grant->id;

            if (LedgerTransaction::query()->where('idempotency_key', $key)->exists()) {
                continue;
            }

            $user = User::query()->find($wallet->user_id);
            $tx = $this->createHeader([
                'type' => 'bonus_expire',
                'user_id' => (int) $wallet->user_id,
                'user_uuid' => $user?->uuid,
                'username' => $user?->username,
                'amount_micros' => -$amount,
                'regular_delta' => 0,
                'bonus_delta' => -$amount,
                'meta' => ['grant_id' => (int) $grant->id],
                'actor_id' => null,
                'actor_kind' => 'scheduler',
                'idempotency_key' => $key,
            ]);

            $balanceAfter = max(0, (int) $wallet->bonus_micros - $amount);

            LedgerEntry::create([
                'tx_id' => $tx->id,
                'user_id' => (int) $wallet->user_id,
                'user_uuid' => $user?->uuid,
                'wallet_id' => $wallet->id,
                'account' => 'bonus',
                'amount_micros' => -$amount,
                'balance_after_micros' => $balanceAfter,
                'bonus_grant_id' => $grant->id,
                'created_at' => now('UTC'),
            ]);

            $grant->forceFill([
                'remaining_micros' => 0,
                'expired_at' => $now,
            ])->save();

            $wallet->forceFill([
                'bonus_micros' => $balanceAfter,
                'version' => (int) $wallet->version + 1,
            ])->save();

            $expired += $amount;
        }

        return $expired;
    }

    private function scheduleAutoUnlock(int $userId): void
    {
        try {
            DB::afterCommit(function () use ($userId): void {
                try {
                    app(\CoinSystem\Services\Billing\SuspensionManager::class)->autoUnlockForUser($userId);
                } catch (\Throwable $exception) {
                    report($exception);
                }
            });
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    private function settleClaims(Wallet $wallet, int $amount, array $options = []): int
    {
        $remaining = $amount;

        $claims = Claim::query()
            ->where('user_id', $wallet->user_id)
            ->where('remaining_micros', '>', 0)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($claims as $claim) {
            if ($remaining <= 0) {
                break;
            }

            $settle = min($remaining, (int) $claim->remaining_micros);
            $key = 'claim_settle:' . $claim->id;

            if (LedgerTransaction::query()->where('idempotency_key', $key)->exists()) {
                $remaining -= $settle;

                continue;
            }

            $user = User::query()->find($wallet->user_id);
            $tx = $this->createHeader([
                'type' => 'claim_settle',
                'user_id' => (int) $wallet->user_id,
                'user_uuid' => $user?->uuid,
                'username' => $user?->username,
                'amount_micros' => -$settle,
                'regular_delta' => -$settle,
                'bonus_delta' => 0,
                'meta' => ['claim_id' => (int) $claim->id, 'source' => $options['meta']['source'] ?? null],
                'actor_id' => $options['actor_id'] ?? null,
                'actor_kind' => $options['actor_kind'] ?? 'system',
                'idempotency_key' => $key,
            ]);

            $balanceAfter = max(0, (int) $wallet->regular_micros - $settle);

            LedgerEntry::create([
                'tx_id' => $tx->id,
                'user_id' => (int) $wallet->user_id,
                'user_uuid' => $user?->uuid,
                'wallet_id' => $wallet->id,
                'account' => 'regular',
                'amount_micros' => -$settle,
                'balance_after_micros' => $balanceAfter,
                'created_at' => now('UTC'),
            ]);

            $wallet->forceFill([
                'regular_micros' => $balanceAfter,
                'version' => (int) $wallet->version + 1,
            ])->save();

            $claim->forceFill([
                'remaining_micros' => (int) $claim->remaining_micros - $settle,
                'settled_at' => (int) $claim->remaining_micros - $settle <= 0 ? now('UTC') : null,
            ])->save();

            $remaining -= $settle;
        }

        return $amount - $remaining;
    }
}
