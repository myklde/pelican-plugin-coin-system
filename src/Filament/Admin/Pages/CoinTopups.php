<?php

namespace CoinSystem\Filament\Admin\Pages;

use CoinSystem\Filament\Admin\Concerns\CoinAdminPage;
use CoinSystem\Filament\Concerns\EnglishOnly;
use CoinSystem\Jobs\UpdateDiscordTopupNotification;
use CoinSystem\Models\TopupRequest;
use CoinSystem\Services\Topups\TopupService;
use CoinSystem\Support\Micros;
use CoinSystem\Support\Permissions;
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

    public string $approveCoins = '';

    protected static function coinPermission(): string
    {
        return Permissions::TOPUP_VIEW_LIST;
    }

    public function retryDiscord(int $id): void
    {
        $user = auth()->user();

        abort_unless(
            Permissions::allows($user, Permissions::TOPUP_APPROVE)
                || Permissions::allows($user, Permissions::TOPUP_REJECT),
            403,
            'Insufficient permissions.'
        );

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

    public function approve(int $id): void
    {
        $this->authorizeAction(Permissions::TOPUP_APPROVE);
        $this->act($id, 'approve');
    }

    public function reject(int $id): void
    {
        $this->authorizeAction(Permissions::TOPUP_REJECT);
        $this->act($id, 'reject');
    }

    public function reverse(int $id): void
    {
        $this->authorizeAction(Permissions::TOPUP_REVERSE);
        $this->act($id, 'reverse');
    }

    private function authorizeAction(string $permission): void
    {
        $user = auth()->user();

        abort_unless(Permissions::allows($user, $permission), 403, 'Insufficient permissions.');
    }

    private function act(int $id, string $action): void
    {
        $request = TopupRequest::query()->find($id);
        $admin = auth()->user();

        if (! $request || ! $admin) {
            Notification::make()->danger()->title('Request not found')->send();

            return;
        }

        if ($action === 'reverse' && trim($this->note) === '') {
            Notification::make()->danger()->title('Reason required')->send();

            return;
        }

        $approvedCoins = null;

        if ($action === 'approve' && trim($this->approveCoins) !== '') {
            try {
                $approvedCoins = Micros::parse($this->approveCoins);
            } catch (\Throwable) {
                Notification::make()->danger()->title('Invalid coin amount')->body('Enter a positive number of coins with up to 6 decimal places.')->send();

                return;
            }

            if ($approvedCoins <= 0) {
                Notification::make()->danger()->title('Invalid coin amount')->body('The credited coin amount must be positive.')->send();

                return;
            }
        }

        try {
            $service = app(TopupService::class);
            $note = trim($this->note) !== '' ? trim($this->note) : null;

            match ($action) {
                'approve' => $service->approve($request, $admin, $note, $approvedCoins),
                'reject' => $service->reject($request, $admin, $note),
                'reverse' => $service->reverse($request, $admin, (string) $note),
            };

            $message = match ($action) {
                'approve' => 'Top-up request approved successfully.',
                'reject' => 'Top-up request rejected successfully.',
                'reverse' => 'Top-up reversed successfully.',
                default => 'Action completed successfully.',
            };

            $this->reset('note', 'approveCoins');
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
        $query = TopupRequest::query()->with('user')->orderByDesc('id');

        if ($this->status !== '') {
            $query->where('status', $this->status);
        }

        $service = app(TopupService::class);
        $counts = TopupRequest::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');
        $user = auth()->user();

        return [
            'requests' => $query->limit(100)->get(),
            'counts' => $counts,
            'pendingCount' => (int) ($counts['pending'] ?? 0),
            'formatCoins' => fn (int $micros): string => $service->formatCoins($micros),
            'formatRequestAmount' => fn (TopupRequest $request): string => $service->formatCoins($request->requestedMicros()),
            'formatCreditedAmount' => fn (TopupRequest $request): ?string => ($request->creditedMicros() !== null && $request->creditedMicros() !== $request->requestedMicros())
                ? $service->formatCoins((int) $request->creditedMicros())
                : null,
            'methodLabel' => fn (?string $key): string => $service->methodLabel($key),
            'canApprove' => Permissions::allows($user, Permissions::TOPUP_APPROVE),
            'canReject' => Permissions::allows($user, Permissions::TOPUP_REJECT),
            'canReverse' => Permissions::allows($user, Permissions::TOPUP_REVERSE),
        ];
    }
}
