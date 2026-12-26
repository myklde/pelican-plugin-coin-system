<?php

namespace CoinSystem\Filament\Admin\Pages;

use CoinSystem\Filament\Concerns\EnglishOnly;

use CoinSystem\Filament\Admin\Concerns\CoinAdminPage;
use CoinSystem\Models\BillingCharge;
use CoinSystem\Models\LedgerTransaction;
use CoinSystem\Models\Wallet;
use CoinSystem\Services\Settings\SettingsRepository;
use CoinSystem\Support\Micros;
use CoinSystem\Support\Permissions;
use CoinSystem\Support\TransactionLabels;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;

class CoinStatistics extends Page
{
    use EnglishOnly;

    use CoinAdminPage;

    protected static string|\BackedEnum|null $navigationIcon = 'tabler-chart-bar';

    protected static ?string $navigationLabel = 'Statistics';

    protected static ?string $title = 'Coin Statistics';

    protected static ?string $slug = 'coin-system/statistics';

    protected static string|\UnitEnum|null $navigationGroup = 'Coin-System';

    protected static ?int $navigationSort = 7;

    protected string $view = 'coin-system::admin.statistics';

    protected static function coinPermission(): string
    {
        return Permissions::STATISTICS_VIEW;
    }

    public string $from = '';
    public string $to = '';
    public string $userId = '';
    public string $serverId = '';
    public string $type = '';

    public function mount(): void
    {
        $this->from = now('UTC')->subDays(30)->toDateString();
        $this->to = now('UTC')->toDateString();
    }

    protected function getViewData(): array
    {
        $settings = app(SettingsRepository::class);
        $from = $this->from !== '' ? $this->from . ' 00:00:00' : now('UTC')->subDays(30)->startOfDay();
        $to = $this->to !== '' ? $this->to . ' 23:59:59' : now('UTC')->endOfDay();

        $base = LedgerTransaction::query()->whereBetween('created_at', [$from, $to]);
        if ($this->userId !== '') {
            $base->where('user_id', (int) $this->userId);
        }
        if ($this->serverId !== '') {
            $base->where('server_id', (int) $this->serverId);
        }
        if ($this->type !== '') {
            $base->where('type', $this->type);
        }

        $byType = (clone $base)->selectRaw('type, COUNT(*) as count, SUM(amount_micros) as total')->groupBy('type')->orderByDesc('total')->get();

        $billing = (int) abs((int) (clone $base)->where('type', 'billing')->sum('amount_micros'));
        $manual = (int) (clone $base)->where('type', 'admin_adjust')->where('amount_micros', '>', 0)->sum('amount_micros');
        $topup = (int) (clone $base)->where('type', 'topup')->sum('amount_micros');
        $transfer = (int) abs((int) (clone $base)->where('type', 'transfer_out')->sum('amount_micros'));

        $charges = BillingCharge::query()->whereBetween('minute_at', [$from, $to]);
        if ($this->serverId !== '') {
            $charges->where('server_id', (int) $this->serverId);
        }
        if ($this->userId !== '') {
            $charges->where('owner_id', (int) $this->userId);
        }

        $topServers = (clone $charges)->selectRaw('server_id, server_uuid, SUM(total_micros) as total')->whereNotNull('server_id')->groupBy('server_id', 'server_uuid')->orderByDesc('total')->limit(10)->get();
        $topUsers = (clone $charges)->selectRaw('owner_id, SUM(total_micros) as total')->groupBy('owner_id')->orderByDesc('total')->limit(10)->get();

        return [
            'billing' => $billing,
            'manual' => $manual,
            'topup' => $topup,
            'transfer' => $transfer,
            'byType' => $byType,
            'topServers' => $topServers,
            'topUsers' => $topUsers,
            'wallets' => Wallet::query()->count(),
            'frozen' => Wallet::query()->whereNotNull('frozen_at')->count(),
            'supply' => (int) Wallet::query()->sum(DB::raw('regular_micros + bonus_micros')),
            'typeLabels' => TransactionLabels::all(),
            'format' => fn (int $micros): string => Micros::format($micros, $settings->int('currency.decimals', 2)) . ' ' . $settings->get('currency.symbol', '🪙'),
        ];
    }
}
