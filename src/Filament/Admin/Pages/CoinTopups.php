<?php

namespace CoinSystem\Filament\Admin\Pages;

use CoinSystem\Filament\Concerns\EnglishOnly;

use App\Models\Role;
use App\Models\User;
use CoinSystem\Filament\Admin\Concerns\CoinAdminPage;
use CoinSystem\Jobs\UpdateDiscordTopupNotification;
use CoinSystem\Models\TopupRequest;
use CoinSystem\Services\Audit\AuditLogger;
use CoinSystem\Services\Settings\SettingsRepository;
use CoinSystem\Services\Topups\TopupService;
use CoinSystem\Support\Micros;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class CoinTopups extends Page
{
    use EnglishOnly;

    use CoinAdminPage;

    protected static string|\BackedEnum|null $navigationIcon = 'tabler-cash-banknote';

    protected static ?string $navigationLabel = 'Top-ups';

    protected static ?string $title = 'Top-up Requests';

    protected static ?string $slug = 'coin-system/topups';

    protected static string|\UnitEnum|null $navigationGroup = 'Coin-System';

    protected static ?int $navigationSort = 4;

    protected string $view = 'coin-system::admin.topups';

    public string $status = 'pending';

    public string $note = '';

    public ?int $revealedRequestId = null;

    public string $revealedCode = '';

    public string $revealedType = 'paysafecard';

    public function showCode(int $id, AuditLogger $audit): void
    {
        $this->authorizeCodeAccess();
        $request = TopupRequest::query()->findOrFail($id);

        if (! $request->paysafecard_code) {
            Notification::make()->warning()->title('No Paysafecard PIN is stored for this request.')->send();

            return;
        }

        $this->revealedRequestId = (int) $request->id;
        $this->revealedType = 'paysafecard';
        $this->revealedCode = (string) $request->paysafecard_code;
        $audit->log(
            'topup.paysafecard_viewed',
            'coin_topup_request',
            (int) $request->id,
            [],
            [],
            'Admin viewed Paysafecard PIN',
            auth()->id(),
            'admin'
        );
    }

    public function showSteamCode(int $id, AuditLogger $audit): void
    {
        $this->authorizeCodeAccess();
        $request = TopupRequest::query()->findOrFail($id);

        if (! $request->steam_code) {
            Notification::make()->warning()->title('No Steam Gift Card code is stored for this request.')->send();

            return;
        }

        $this->revealedRequestId = (int) $request->id;
        $this->revealedType = 'steam';
        $this->revealedCode = (string) $request->steam_code;
        $audit->log(
            'topup.steam_viewed',
            'coin_topup_request',
            (int) $request->id,
            [],
            [],
            'Admin viewed Steam Gift Card code',
            auth()->id(),
            'admin'
        );
    }

    public function hideCode(): void
    {
        $this->revealedRequestId = null;
        $this->revealedType = 'paysafecard';
        $this->revealedCode = '';
    }

    public function retryDiscord(int $id): void
    {
        $this->authorizeCodeAccess();
        $request = TopupRequest::query()->find($id);

        if (! $request) {
            Notification::make()->danger()->title('Request not found.')->send();

            return;
        }

        if (! $request->discord_message_id || ! $request->discord_message_channel_id) {
            Notification::make()->warning()->title('No original Discord message reference exists.')->send();

            return;
        }

        UpdateDiscordTopupNotification::dispatch((int) $request->id);
        Notification::make()->success()->title('Discord status update queued successfully.')->send();
    }

    public function updatedStatus(): void
    {
        $this->hideCode();
    }

    private function authorizeCodeAccess(): void
    {
        $user = auth()->user();

        abort_unless(
            $user !== null && ($user->isRootAdmin() || $user->can('viewList coinWallet')),
            403,
            'Insufficient permissions.'
        );
    }

    public function approve(int $id): void
    {
        $this->act($id, 'approve');
    }

    public function reject(int $id): void
    {
        $this->act($id, 'reject');
    }

    public function reverse(int $id): void
    {
        $this->act($id, 'reverse');
    }

    private function act(int $id, string $action): void
    {
        $request = TopupRequest::query()->find($id);
        $admin = auth()->user() ?? User::query()->role(Role::ROOT_ADMIN)->first();

        if (! $request || ! $admin) {
            Notification::make()->danger()->title('Request not found')->send();

            return;
        }

        if ($action !== 'approve' && trim($this->note) === '') {
            Notification::make()->danger()->title('Reason required')->send();

            return;
        }

        try {
            $service = app(TopupService::class);

            match ($action) {
                'approve' => $service->approve($request, $admin, $this->note ?: null),
                'reject' => $service->reject($request, $admin, $this->note),
                'reverse' => $service->reverse($request, $admin, $this->note),
            };

            $message = match ($action) {
                'approve' => 'Top-up request approved successfully.',
                'reject' => 'Top-up request rejected successfully.',
                'reverse' => 'Top-up reversed successfully.',
                default => 'Action completed successfully.',
            };

            if ($this->revealedRequestId === $id) {
                $this->hideCode();
            }

            $this->reset('note');
            Notification::make()->success()->title($message)->send();
        } catch (\Throwable $exception) {
            report($exception);

            Notification::make()
                ->danger()
                ->title('The operation could not be completed.')
                ->body($exception instanceof \RuntimeException ? $exception->getMessage() : 'Please check the logs and try again.')
                ->send();
        }
    }

    protected function getViewData(): array
    {
        $settings = app(SettingsRepository::class);
        $query = TopupRequest::query()->with('user')->orderByDesc('id');

        if ($this->status !== '') {
            $query->where('status', $this->status);
        }

        $service = app(TopupService::class);
        $counts = TopupRequest::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return [
            'requests' => $query->limit(100)->get(),
            'counts' => $counts,
            'pendingCount' => (int) ($counts['pending'] ?? 0),
            'paymentSymbol' => $service->currencySymbol(),
            'formatPayment' => fn (int $cents, ?string $symbol = null): string => $service->formatPayment($cents, $symbol),
            'formatRequestAmount' => fn (TopupRequest $request): string => $service->formatRequestAmount($request),
            'format' => fn (int $micros): string => Micros::format($micros, $settings->int('currency.decimals', 2)) . ' ' . $settings->get('currency.symbol', '🪙'),
            'methodLabel' => fn (string $key): string => $service->methodLabel($key),
        ];
    }
}
