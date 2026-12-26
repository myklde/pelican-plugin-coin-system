<?php

namespace CoinSystem\Filament\Admin\Concerns;

use CoinSystem\Support\Permissions;

trait CoinAdminPage
{
    protected static function coinPermission(): string
    {
        return Permissions::DASHBOARD_VIEW;
    }

    public static function canAccess(): bool
    {
        return Permissions::allows(auth()->user(), static::coinPermission());
    }
}
