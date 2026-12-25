<?php

namespace CoinSystem\Filament\App\Pages;

use CoinSystem\Filament\Concerns\EnglishOnly;

use CoinSystem\Models\TopupRequest;
use CoinSystem\Services\Ledger\LedgerService;
use CoinSystem\Services\Settings\SettingsRepository;
use CoinSystem\Services\Topups\TopupService;
use CoinSystem\Support\Micros;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class Topups extends Page
{
    use EnglishOnly;

    protected static string|\BackedEnum|null $navigationIcon = 'tabler-cash-banknote';

    protected static ?string $navigationLabel = 'Top up';

    protected static ?string $title = 'Top up coins';

    protected static ?string $slug = 'coins/topups';

    protected static ?int $navigationSort = 12;

    protected string $view = 'coin-system::topups';

    public string $eur = '';

    public string $paysafecardCode = '';

    public string $steamCode = '';

    public string $method = 'paysafecard';

    public static function canAccess(): bool
    {
        return auth()->check();
    }

    public function submit(TopupService $topups): void
    {
        if (! in_array($this->method, ['paysafecard', 'steam'], true)) {
            Notification::make()->danger()->title('Payment method required.')->body('Select Paysafecard or Steam Gift Card.')->send();

            return;
        }

        if ($this->method === 'paysafecard' && trim($this->paysafecardCode) === '') {
            Notification::make()->danger()->title('Paysafecard PIN required.')->body('Enter the PIN from your Paysafecard before submitting.')->send();

            return;
        }

        if ($this->method === 'steam' && trim($this->steamCode) === '') {
            Notification::make()->danger()->title('Steam Gift Card code required.')->body('Enter the code from your Steam Gift Card before submitting.')->send();

            return;
        }

        try {
            $cents = (int) round(((float) str_replace(',', '.', $this->eur)) * 100);
            $request = $topups->create(
                auth()->user(),
                $cents,
                $this->method,
                null,
                null,
                $this->method === 'paysafecard' ? $this->paysafecardCode : null,
                $this->method === 'steam' ? $this->steamCode : null,
            );
            Notification::make()->success()->title('Top-up request created successfully.')->body('Request #' . $request->id . ' is awaiting manual review.')->send();
            $this->reset('eur', 'paysafecardCode', 'steamCode');
        } catch (\Throwable $exception) {
            Notification::make()->danger()->title('Top-up failed')->body($exception->getMessage())->send();
        }
    }

    public function cancel(int $id, TopupService $topups): void
    {
        try {
            $topups->cancel(auth()->user(), $id);
            Notification::make()->success()->title('Top-up request cancelled successfully.')->send();
        } catch (\Throwable $exception) {
            Notification::make()->danger()->title('Cancellation failed')->body($exception->getMessage())->send();
        }
    }

    protected function getViewData(): array
    {
        $service = app(TopupService::class);
        $settings = app(SettingsRepository::class);
        $eur = (float) str_replace(',', '.', $this->eur);
        $quote = $service->quote((int) round($eur * 100));

        return [
            'config' => $service->config(),
            'quote' => $quote,
            'requests' => TopupRequest::query()->where('user_id', auth()->id())->orderByDesc('id')->limit(20)->get(),
            'instructionsHtml' => $service->instructionsHtml(),
            'methodLabel' => fn (string $key): string => $service->methodLabel($key),
            'discordUrl' => $settings->get('topup.discord_url', ''),
            'balance' => app(LedgerService::class)->balances((int) auth()->id()),
            'paymentSymbol' => $service->currencySymbol(),
            'formatPayment' => fn (int $cents, ?string $symbol = null): string => $service->formatPayment($cents, $symbol),
            'formatRequestAmount' => fn (TopupRequest $request): string => $service->formatRequestAmount($request),
            'format' => fn (int $micros): string => Micros::format($micros, $settings->int('currency.decimals', 2)) . ' ' . $settings->get('currency.symbol', '🪙'),
        ];
    }
}
