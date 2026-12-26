<?php

namespace CoinSystem\Filament\App\Pages;

use CoinSystem\Filament\Concerns\EnglishOnly;
use CoinSystem\Models\TopupRequest;
use CoinSystem\Services\Ledger\LedgerService;
use CoinSystem\Services\Settings\SettingsRepository;
use CoinSystem\Services\Topups\TopupService;
use CoinSystem\Support\Micros;
use CoinSystem\Support\Permissions;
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

    public string $coins = '';

    public string $message = '';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null
            && (Permissions::canUseSelfService($user, Permissions::TOPUP_CREATE)
                || Permissions::canUseSelfService($user, Permissions::TOPUP_VIEW_OWN));
    }

    public function submit(TopupService $topups): void
    {
        $user = auth()->user();

        if ($user === null) {
            abort(403);
        }

        try {
            $micros = Micros::parse($this->coins);

            if ($micros <= 0) {
                throw new \RuntimeException('Enter a coin amount greater than zero.');
            }

            $message = trim($this->message);

            if (mb_strlen($message) > 2000) {
                throw new \RuntimeException('The message must not exceed 2000 characters.');
            }

            $request = $topups->create($user, $micros, $message !== '' ? $message : null);

            Notification::make()
                ->success()
                ->title('Top-up request created successfully.')
                ->body('Request #' . $request->id . ' is awaiting manual review.')
                ->send();

            $this->reset('coins', 'message');
        } catch (\Throwable $exception) {
            Notification::make()
                ->danger()
                ->title('Top-up request failed')
                ->body($exception->getMessage())
                ->send();
        }
    }

    public function cancel(int $id, TopupService $topups): void
    {
        $user = auth()->user();

        if ($user === null) {
            abort(403);
        }

        try {
            $topups->cancel($user, $id);
            Notification::make()->success()->title('Top-up request cancelled successfully.')->send();
        } catch (\Throwable $exception) {
            Notification::make()->danger()->title('Cancellation failed')->body($exception->getMessage())->send();
        }
    }

    protected function getViewData(): array
    {
        $user = auth()->user();
        $service = app(TopupService::class);
        $settings = app(SettingsRepository::class);

        $canViewOwn = $user !== null && Permissions::canUseSelfService($user, Permissions::TOPUP_VIEW_OWN);

        return [
            'requests' => $user && $canViewOwn
                ? TopupRequest::query()->where('user_id', $user->id)->orderByDesc('id')->limit(50)->get()
                : collect(),
            'formatCoins' => fn (int $micros): string => $service->formatCoins($micros),
            'formatRequestAmount' => fn (TopupRequest $request): string => $service->formatCoins($request->requestedMicros()),
            'methodLabel' => fn (?string $key): string => $service->methodLabel($key),
            'supportUrl' => $service->supportUrl(),
            'topupInformation' => trim((string) $settings->get('topup.information', '')),
            'decimals' => $settings->int('currency.decimals', 2),
            'balance' => $user ? app(LedgerService::class)->balances((int) $user->id) : [],
        ];
    }
}
