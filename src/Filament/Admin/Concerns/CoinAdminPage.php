<?php

namespace CoinSystem\Filament\Admin\Concerns;

trait CoinAdminPage
{
    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && ($user->isRootAdmin() || $user->can('viewList coinWallet'));
    }
}
