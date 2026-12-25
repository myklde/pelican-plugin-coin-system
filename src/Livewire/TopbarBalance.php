<?php

namespace CoinSystem\Livewire;

use CoinSystem\Filament\App\Pages\WalletOverview;
use CoinSystem\Services\Ledger\LedgerService;
use CoinSystem\Services\Settings\SettingsRepository;
use CoinSystem\Support\Micros;
use Livewire\Component;

class TopbarBalance extends Component
{
    public function render()
    {
        $user = auth()->user();

        if (! $user) {
            return view('coin-system::livewire.topbar-balance', [
                'balance' => 0,
                'regular' => 0,
                'bonus' => 0,
                'display' => '0',
                'url' => url('/coins'),
                'frozen' => false,
            ]);
        }

        $settings = app(SettingsRepository::class);
        $balances = app(LedgerService::class)->balances((int) $user->id);
        $decimals = $settings->int('currency.decimals', 2);
        $symbol = $settings->get('currency.symbol', '🪙');

        try {
            $url = WalletOverview::getUrl(panel: 'app');
        } catch (\Throwable) {
            $url = url('/coins');
        }

        $wallet = app(\CoinSystem\Services\Ledger\WalletService::class)->findOrCreate((int) $user->id);

        return view('coin-system::livewire.topbar-balance', [
            'balance' => $balances['total'],
            'regular' => $balances['regular'],
            'bonus' => $balances['bonus'],
            'display' => Micros::format($balances['total'], $decimals) . ' ' . $symbol,
            'regularDisplay' => Micros::format($balances['regular'], $decimals),
            'bonusDisplay' => Micros::format($balances['bonus'], $decimals),
            'symbol' => $symbol,
            'url' => $url,
            'frozen' => $wallet->isFrozen(),
        ]);
    }
}
