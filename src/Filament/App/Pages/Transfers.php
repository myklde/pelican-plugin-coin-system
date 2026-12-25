<?php

namespace CoinSystem\Filament\App\Pages;

use CoinSystem\Filament\Concerns\EnglishOnly;

use App\Models\User;
use CoinSystem\Services\Ledger\LedgerService;
use CoinSystem\Services\Settings\SettingsRepository;
use CoinSystem\Services\Transfers\TransferService;
use CoinSystem\Support\Micros;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Str;

class Transfers extends Page
{
    use EnglishOnly;

    protected static string|\BackedEnum|null $navigationIcon = 'tabler-arrows-exchange';

    protected static ?string $navigationLabel = 'Transfer';

    protected static ?string $title = 'Transfer coins';

    protected static ?string $slug = 'coins/transfers';

    protected static ?int $navigationSort = 13;

    protected string $view = 'coin-system::transfers';

    public string $recipient = '';

    public string $amount = '';

    public string $note = '';

    public string $idempotencyKey = '';

    public static function canAccess(): bool
    {
        return auth()->check();
    }

    public function mount(): void
    {
        $this->idempotencyKey = (string) Str::uuid();
    }

    public function submit(TransferService $transfers): void
    {
        try {
            $recipient = User::query()
                ->where('username', $this->recipient)
                ->orWhere('email', $this->recipient)
                ->first();

            if (! $recipient) {
                throw new \RuntimeException('Recipient not found.');
            }

            $micros = Micros::parse($this->amount);
            $transfer = $transfers->transfer(auth()->user(), $recipient, $micros, $this->note ?: null, $this->idempotencyKey);
            $transfers->notifyCompleted($transfer);

            $this->reset('amount', 'note');
            $this->idempotencyKey = (string) Str::uuid();
            Notification::make()->success()->title('Coins transferred successfully.')->send();
        } catch (\Throwable $exception) {
            Notification::make()->danger()->title('Transfer failed')->body($exception->getMessage())->send();
        }
    }

    protected function getViewData(): array
    {
        $settings = app(SettingsRepository::class);
        $balances = app(LedgerService::class)->balances((int) auth()->id());

        return [
            'balances' => $balances,
            'transfersEnabled' => $settings->bool('transfers.enabled', true),
            'minimumTransfer' => $settings->int('transfers.min_micros', 0),
            'format' => fn (int $micros): string => Micros::format($micros, $settings->int('currency.decimals', 2)) . ' ' . $settings->get('currency.symbol', '🪙'),
        ];
    }
}
