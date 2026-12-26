<?php

namespace CoinSystem\Policies;

use App\Models\User;
use CoinSystem\Support\Permissions;
use Illuminate\Database\Eloquent\Model;

class LedgerTransactionPolicy
{
    public function viewAny(User $user): bool
    {
        return Permissions::allows($user, Permissions::LEDGER_VIEW_LIST);
    }

    public function view(User $user, Model $model): bool
    {
        return Permissions::allows($user, Permissions::LEDGER_VIEW);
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
}
