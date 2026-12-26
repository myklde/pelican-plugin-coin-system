<?php

namespace CoinSystem\Filament\Admin\Pages;

use CoinSystem\Filament\Concerns\EnglishOnly;

use CoinSystem\Filament\Admin\Concerns\CoinAdminPage;
use CoinSystem\Models\BillingCharge;
use CoinSystem\Models\BillingGap;
use CoinSystem\Models\BillingRun;
use CoinSystem\Models\Claim;
use CoinSystem\Models\LedgerTransaction;
use CoinSystem\Models\TopupRequest;
use CoinSystem\Models\Wallet;
use CoinSystem\Services\Settings\SettingsRepository;
use CoinSystem\Support\Permissions;
use CoinSystem\Support\Micros;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;

class CoinDashboard extends Page
{
    use EnglishOnly;

    use CoinAdminPage;

    protected static string|\BackedEnum|null $navigationIcon = 'tabler-coin';

    protected static ?string $navigationLabel = 'Dashboard';

    protected static ?string $title = 'Coin-System Dashboard';

    protected static ?string $slug = 'coin-system';

    protected static string|\UnitEnum|null $navigationGroup = 'Coin-System';

    protected static ?int $navigationSort = 1;

    protected string $view = 'coin-system::admin.dashboard';

    protected static function coinPermission(): string
    {
        return Permissions::DASHBOARD_VIEW;
    }

    protected function getViewData(): array
    {
        $settings = app(SettingsRepository::class);
        $billing = (int) abs((int) LedgerTransaction::query()->where('type', 'billing')->sum('amount_micros'));
        $manual = (int) LedgerTransaction::query()->where('type', 'admin_adjust')->where('amount_micros', '>', 0)->sum('amount_micros');
        $transfers = (int) abs((int) LedgerTransaction::query()->where('type', 'transfer_out')->sum('amount_micros'));
        $topups = (int) TopupRequest::query()
            ->where('status', 'approved')
            ->selectRaw('SUM(COALESCE(credited_coins_micros, coins_micros)) as total')
            ->value('total');

        $topServers = BillingCharge::query()
            ->leftJoin('servers', 'servers.id', '=', 'coin_billing_charges.server_id')
            ->selectRaw('coin_billing_charges.server_id, coin_billing_charges.server_uuid, MAX(servers.name) as server_name, SUM(coin_billing_charges.total_micros) as total')
            ->whereNotNull('coin_billing_charges.server_id')
            ->groupBy('coin_billing_charges.server_id', 'coin_billing_charges.server_uuid')
            ->orderByDesc('total')
            ->limit(5)
            ->get();

        $topUsers = BillingCharge::query()
            ->leftJoin('users', 'users.id', '=', 'coin_billing_charges.owner_id')
            ->selectRaw('coin_billing_charges.owner_id, MAX(users.username) as username, SUM(coin_billing_charges.total_micros) as total')
            ->groupBy('coin_billing_charges.owner_id')
            ->orderByDesc('total')
            ->limit(5)
            ->get();

        $lastRun = BillingRun::query()->latest('id')->first();
        $lastSample = DB::getSchemaBuilder()->hasTable('coin_usage_samples')
            ? DB::table('coin_usage_samples')->max('measured_at')
            : null;

        return [
            'wallets' => Wallet::query()->count(),
            'frozen' => Wallet::query()->whereNotNull('frozen_at')->count(),
            'supply' => (int) Wallet::query()->sum(DB::raw('regular_micros + bonus_micros')),
            'billing' => $billing,
            'manual' => $manual,
            'transfers' => $transfers,
            'topups' => $topups,
            'topServers' => $topServers,
            'topUsers' => $topUsers,
            'lastRun' => $lastRun,
            'lastSample' => $lastSample,
            'pendingTopups' => TopupRequest::query()->where('status', 'pending')->count(),
            'openGaps' => BillingGap::query()->whereNull('resolved_at')->count(),
            'claims' => (int) Claim::query()->where('remaining_micros', '>', 0)->sum('remaining_micros'),
            'failedJobs' => DB::table('failed_jobs')->count(),
            'billingEnabled' => $settings->bool('billing.enabled', false),
            'billingPaused' => $settings->bool('billing.paused', false) || $settings->bool('billing.maintenance', false),
            'billingState' => ! $settings->bool('billing.enabled', false)
                ? 'Disabled'
                : (($settings->bool('billing.paused', false) || $settings->bool('billing.maintenance', false)) ? 'Paused' : 'Running'),
            'format' => fn (int $micros): string => Micros::format($micros, $settings->int('currency.decimals', 2)) . ' ' . $settings->get('currency.symbol', '🪙'),
        ];
    }
}
