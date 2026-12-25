<?php

namespace CoinSystem\Policies;

use App\Models\User;
use App\Policies\DefaultAdminPolicies;

class WalletPolicy
{
    use DefaultAdminPolicies;

    protected string $modelName = 'coinWallet';

    public function adjust(User $user): bool
    {
        return $user->can('adjust coinWallet');
    }

    public function freeze(User $user): bool
    {
        return $user->can('freeze coinWallet');
    }

    public function toggleTransfers(User $user): bool
    {
        return $user->can('toggleTransfers coinWallet');
    }
}
