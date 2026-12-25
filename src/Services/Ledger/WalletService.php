<?php

namespace CoinSystem\Services\Ledger;

use CoinSystem\Models\Wallet;
use Illuminate\Support\Facades\DB;

class WalletService
{
    public function findOrCreate(int $userId, bool $lock = false): Wallet
    {
        $query = Wallet::query()->where('user_id', $userId);

        if ($lock) {
            $query->lockForUpdate();
        }

        $wallet = $query->first();

        if ($wallet) {
            return $wallet;
        }

        try {
            return Wallet::create(['user_id' => $userId]);
        } catch (\Illuminate\Database\QueryException $exception) {
            if ((string) $exception->getCode() !== '23000') {
                throw $exception;
            }

            $query = Wallet::query()->where('user_id', $userId);
            if ($lock) {
                $query->lockForUpdate();
            }

            return $query->firstOrFail();
        }
    }

    /** @return array{regular:int,bonus:int,total:int} */
    public function balances(int $userId): array
    {
        $wallet = $this->findOrCreate($userId);

        return [
            'regular' => (int) $wallet->regular_micros,
            'bonus' => (int) $wallet->bonus_micros,
            'total' => (int) $wallet->regular_micros + (int) $wallet->bonus_micros,
        ];
    }

    public function backfillWallets(): int
    {
        $created = 0;

        DB::table('users')->select('id')->orderBy('id')->chunk(200, function ($users) use (&$created): void {
            foreach ($users as $user) {
                $wallet = Wallet::query()->firstOrCreate(['user_id' => (int) $user->id]);
                if ($wallet->wasRecentlyCreated) {
                    $created++;
                }
            }
        });

        return $created;
    }
}
