<?php

namespace CoinSystem\Filament\App\Pages;

use CoinSystem\Filament\Concerns\EnglishOnly;

use CoinSystem\Services\Ledger\TransactionFeedService;
use CoinSystem\Services\Settings\SettingsRepository;
use CoinSystem\Support\Micros;
use CoinSystem\Support\TransactionLabels;
use Filament\Pages\Page;

class TransactionHistory extends Page
{
    use EnglishOnly;

    protected static string|\BackedEnum|null $navigationIcon = 'tabler-list-details';

    protected static ?string $navigationLabel = 'Transactions';

    protected static ?string $title = 'Coin Transactions';

    protected static ?string $slug = 'coins/transactions';

    protected static ?int $navigationSort = 11;

    protected string $view = 'coin-system::transaction-history';

    public string $type = '';

    public string $from = '';

    public string $to = '';

    public static function canAccess(): bool
    {
        return auth()->check();
    }

    protected function getViewData(): array
    {
        $settings = app(SettingsRepository::class);
        $entries = app(TransactionFeedService::class)->feed(
            (int) auth()->id(),
            null,
            $this->type,
            $this->from !== '' ? $this->from : null,
            $this->to !== '' ? $this->to : null,
            25
        );

        return [
            'entries' => $entries,
            'decimals' => $settings->int('currency.decimals', 2),
            'symbol' => $settings->get('currency.symbol', '🪙'),
            'typeLabels' => TransactionLabels::all(),
            'format' => fn (int $micros): string => Micros::format($micros, $settings->int('currency.decimals', 2)) . ' ' . $settings->get('currency.symbol', '🪙'),
        ];
    }
}
