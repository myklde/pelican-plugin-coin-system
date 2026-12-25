<?php

namespace CoinSystem\Support;

use App\Models\User;

final class UserLookup
{
    public static function find(string|int $identifier): ?User
    {
        if (is_numeric($identifier)) {
            $user = User::query()->find((int) $identifier);
            if ($user) {
                return $user;
            }
        }

        return User::query()
            ->where('username', (string) $identifier)
            ->orWhere('email', (string) $identifier)
            ->first();
    }
}
