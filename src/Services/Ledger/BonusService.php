<?php

namespace CoinSystem\Services\Ledger;

use CoinSystem\Models\BonusGrant;
use Illuminate\Support\Collection;

class BonusService
{
    /** @return Collection<int, BonusGrant> */
    public function usableGrants(int $userId, \DateTimeInterface $now, bool $lock = true): Collection
    {
        $query = BonusGrant::query()
            ->where('user_id', $userId)
            ->where('remaining_micros', '>', 0)
            ->where(function ($query) use ($now): void {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', $now);
            })
            ->orderByRaw('CASE WHEN expires_at IS NULL THEN 1 ELSE 0 END')
            ->orderBy('expires_at')
            ->orderBy('id');

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->get();
    }

    /** @return Collection<int, BonusGrant> */
    public function dueGrants(int $userId, \DateTimeInterface $now, bool $lock = true): Collection
    {
        $query = BonusGrant::query()
            ->where('user_id', $userId)
            ->where('remaining_micros', '>', 0)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $now)
            ->orderBy('expires_at')
            ->orderBy('id');

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->get();
    }

    public function availableBonus(int $userId, \DateTimeInterface $now): int
    {
        return (int) $this->usableGrants($userId, $now, false)->sum('remaining_micros');
    }

    /** @return array<int, array{grant: BonusGrant, amount: int}> */
    public function planConsumption(int $userId, int $amount, \DateTimeInterface $now): array
    {
        $remaining = max(0, $amount);
        $plan = [];

        foreach ($this->usableGrants($userId, $now) as $grant) {
            if ($remaining <= 0) {
                break;
            }

            $take = min($remaining, (int) $grant->remaining_micros);

            if ($take <= 0) {
                continue;
            }

            $plan[] = ['grant' => $grant, 'amount' => $take];
            $remaining -= $take;
        }

        return $plan;
    }
}
