<?php

namespace CoinSystem\Support;

use App\Models\Role;
use App\Models\User;

/**
 * Central permission names and authorization helpers.
 *
 * Permission names follow Pelican's "<action> <model>" convention from
 * App\Models\Role::registerCustomPermissions().
 */
final class Permissions
{
    public const WALLET_VIEW_LIST = 'viewList coinWallet';
    public const WALLET_VIEW = 'view coinWallet';
    public const WALLET_CREDIT = 'credit coinWallet';
    public const WALLET_DEBIT = 'debit coinWallet';
    public const WALLET_FREEZE = 'freeze coinWallet';
    public const WALLET_TOGGLE_TRANSFERS = 'toggleTransfers coinWallet';
    public const WALLET_GRANT_BONUS = 'grantBonus coinWallet';
    public const WALLET_EXCLUDE = 'excludeFromBilling coinWallet';

    public const LEDGER_VIEW_LIST = 'viewList coinLedgerTransaction';
    public const LEDGER_VIEW = 'view coinLedgerTransaction';

    public const TOPUP_CREATE = 'create coinTopupRequest';
    public const TOPUP_VIEW_OWN = 'viewOwn coinTopupRequest';
    public const TOPUP_VIEW_LIST = 'viewList coinTopupRequest';
    public const TOPUP_VIEW = 'view coinTopupRequest';
    public const TOPUP_APPROVE = 'approve coinTopupRequest';
    public const TOPUP_REJECT = 'reject coinTopupRequest';
    public const TOPUP_REVERSE = 'reverse coinTopupRequest';

    public const DASHBOARD_VIEW = 'view coinDashboard';
    public const STATISTICS_VIEW = 'view coinStatistics';
    public const PRICING_VIEW = 'view coinPricing';
    public const PRICING_UPDATE = 'update coinPricing';
    public const SETTINGS_VIEW = 'view coinSettings';
    public const SETTINGS_UPDATE_GENERAL = 'updateGeneral coinSettings';
    public const SETTINGS_UPDATE_BILLING = 'updateBilling coinSettings';
    public const DISCORD_VIEW = 'view coinDiscord';
    public const DISCORD_UPDATE = 'update coinDiscord';
    public const HEALTH_VIEW = 'view coinHealth';
    public const HEALTH_OPERATE = 'operate coinHealth';

    /** @return array<string, list<string>> */
    public static function definitions(): array
    {
        return [
            'coinWallet' => [
                'viewList',
                'view',
                'credit',
                'debit',
                'freeze',
                'toggleTransfers',
                'grantBonus',
                'excludeFromBilling',
            ],
            'coinLedgerTransaction' => ['viewList', 'view'],
            'coinTopupRequest' => ['create', 'viewOwn', 'viewList', 'view', 'approve', 'reject', 'reverse'],
            'coinDashboard' => ['view'],
            'coinStatistics' => ['view'],
            'coinPricing' => ['view', 'update'],
            'coinSettings' => ['view', 'updateGeneral', 'updateBilling'],
            'coinDiscord' => ['view', 'update'],
            'coinHealth' => ['view', 'operate'],
        ];
    }

    public static function register(): void
    {
        if (! class_exists(Role::class)) {
            return;
        }

        Role::registerCustomPermissions(self::definitions());
    }

    public static function allows(?object $user, string $permission): bool
    {
        if ($user === null || ! method_exists($user, 'can')) {
            return false;
        }

        if (method_exists($user, 'isRootAdmin') && $user->isRootAdmin()) {
            return true;
        }

        return $user->can($permission);
    }

    /**
     * User self-service abilities are available to ordinary panel members by
     * default. Users holding an administrator role need the explicit permission.
     */
    public static function canUseSelfService(User $user, string $permission): bool
    {
        if (self::allows($user, $permission)) {
            return true;
        }

        return ! $user->isAdmin();
    }
}
