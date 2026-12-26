<?php

namespace CoinSystem\Policies;

use App\Models\User;
use CoinSystem\Support\Permissions;
use Illuminate\Database\Eloquent\Model;

class WalletPolicy
{
    public function viewAny(User $user): bool
    {
        return Permissions::allows($user, Permissions::WALLET_VIEW_LIST);
    }

    public function view(User $user, Model $model): bool
    {
        return Permissions::allows($user, Permissions::WALLET_VIEW);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Model $model): bool
    {
        return false;
    }

    public function delete(User $user, Model $model): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function adjust(User $user): bool
    {
        return Permissions::allows($user, Permissions::WALLET_CREDIT)
            || Permissions::allows($user, Permissions::WALLET_DEBIT);
    }

    public function credit(User $user): bool
    {
        return Permissions::allows($user, Permissions::WALLET_CREDIT);
    }

    public function debit(User $user): bool
    {
        return Permissions::allows($user, Permissions::WALLET_DEBIT);
    }

    public function freeze(User $user): bool
    {
        return Permissions::allows($user, Permissions::WALLET_FREEZE);
    }

    public function toggleTransfers(User $user): bool
    {
        return Permissions::allows($user, Permissions::WALLET_TOGGLE_TRANSFERS);
    }

    public function grantBonus(User $user): bool
    {
        return Permissions::allows($user, Permissions::WALLET_GRANT_BONUS);
    }

    public function excludeFromBilling(User $user): bool
    {
        return Permissions::allows($user, Permissions::WALLET_EXCLUDE);
    }
}
