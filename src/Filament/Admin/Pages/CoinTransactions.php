<?php

namespace CoinSystem\Filament\Admin\Pages;

use CoinSystem\Filament\Concerns\EnglishOnly;

use CoinSystem\Filament\Admin\Concerns\CoinAdminPage;
use CoinSystem\Models\LedgerEntry;
use CoinSystem\Services\Ledger\TransactionFeedService;
use CoinSystem\Services\Settings\SettingsRepository;
use CoinSystem\Support\Micros;
use CoinSystem\Support\Permissions;
use CoinSystem\Support\TransactionLabels;
use Filament\Pages\Page;

class CoinTransactions extends Page
{
    use EnglishOnly;

    use CoinAdminPage;

    protected static string|\BackedEnum|null $navigationIcon = 'tabler-list-details';

    protected static ?string $navigationLabel = 'Transactions';

    protected static ?string $title = 'All Coin Transactions';

    protected static string|\UnitEnum|null $navigationGroup = 'Coin-System';

    protected static ?int $navigationSort = 3;

    protected string $view = 'coin-system::admin.transactions';

    protected static function coinPermission(): string
    {
        return Permissions::LEDGER_VIEW_LIST;
    }

    public string $userId = '';

    public string $type = '';

    public string $serverId = '';

    public string $from = '';

    public string $to = '';

    public bool $rawLedger = false;

    protected function getViewData(): array
    {
        $settings = app(SettingsRepository::class);
        $userId = $this->userId !== '' ? (int) $this->userId : null;
        $serverId = $this->serverId !== '' ? (int) $this->serverId : null;
        $from = $this->from !== '' ? $this->from : null;
        $to = $this->to !== '' ? $this->to : null;

        if ($this->rawLedger) {
            $query = LedgerEntry::query()->with('transaction')->orderByDesc('id');

            if ($userId !== null) {
                $query->where('user_id', $userId);
            }

            if ($serverId !== null) {
                $query->where('server_id', $serverId);
            }

            if ($this->type !== '') {
                $query->whereHas('transaction', fn ($builder) => $builder->where('type', $this->type));
            }

            if ($from !== null) {
                $query->where('created_at', '>=', $from . ' 00:00:00');
            }

            if ($to !== null) {
                $query->where('created_at', '<=', $to . ' 23:59:59');
            }

            return [
                'rawLedger' => true,
                'rawEntries' => $query->paginate(50),
                'entries' => null,
                'typeLabels' => TransactionLabels::all(),
                'format' => fn (int $micros): string => Micros::format($micros, $settings->int('currency.decimals', 2)) . ' ' . $settings->get('currency.symbol', '🪙'),
            ];
        }

        $entries = app(TransactionFeedService::class)->feed(
            $userId,
            $serverId,
            $this->type,
            $from,
            $to,
            50
        );

        return [
            'rawLedger' => false,
            'rawEntries' => null,
            'entries' => $entries,
            'typeLabels' => TransactionLabels::all(),
            'format' => fn (int $micros): string => Micros::format($micros, $settings->int('currency.decimals', 2)) . ' ' . $settings->get('currency.symbol', '🪙'),
        ];
    }
}
