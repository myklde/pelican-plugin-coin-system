<?php

namespace CoinSystem\Filament\App\Pages;

use CoinSystem\Filament\Concerns\EnglishOnly;

use App\Models\Server;
use CoinSystem\Models\BillingState;
use CoinSystem\Models\BonusGrant;
use CoinSystem\Models\Claim;
use CoinSystem\Models\TopupRequest;
use CoinSystem\Services\Billing\SuspensionManager;
use CoinSystem\Services\Billing\UsageService;
use CoinSystem\Services\Ledger\LedgerService;
use CoinSystem\Services\Ledger\WalletService;
use CoinSystem\Services\Settings\SettingsRepository;
use CoinSystem\Services\Topups\TopupService;
use CoinSystem\Support\Micros;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class WalletOverview extends Page
{
    use EnglishOnly;

    protected static string|\BackedEnum|null $navigationIcon = 'tabler-wallet';

    protected static ?string $navigationLabel = 'Coins';

    protected static ?string $title = 'Coin Overview';

    protected static ?string $slug = 'coins';

    protected static ?int $navigationSort = 10;

    protected string $view = 'coin-system::wallet-overview';

    public static function canAccess(): bool
    {
        return auth()->check();
    }

    public function unlockServer(int $serverId, SuspensionManager $suspension, SettingsRepository $settings): void
    {
        $user = auth()->user();
        $server = Server::query()->where('owner_id', $user->id)->find($serverId);

        if (! $server) {
            Notification::make()->danger()->title('Server not found')->send();

            return;
        }

        $state = BillingState::query()->where('server_id', $server->id)->first();

        if (! $state || $state->status !== 'payment_suspended') {
            Notification::make()->warning()->title('Server is not payment-suspended')->send();

            return;
        }

        $balance = app(LedgerService::class)->balances((int) $user->id)['available'];
        $minimum = max(0, $settings->int('billing.unlock_min_micros', 0));

        if ($minimum > 0 && $balance < $minimum) {
            Notification::make()->danger()->title('Insufficient balance')->body('Top up enough coins first.')->send();

            return;
        }

        if ($minimum <= 0 && $balance <= 0) {
            Notification::make()->danger()->title('No balance')->body('Top up coins first.')->send();

            return;
        }

        if ($suspension->unlock($server, $state, (int) $user->id, 'User manual unlock after top-up')) {
            Notification::make()->success()->title('Server unlocked successfully.')->body('You can now start the server manually.')->send();
        } else {
            Notification::make()->danger()->title('Unlock failed')->send();
        }
    }

    protected function getViewData(): array
    {
        $user = auth()->user();
        $wallets = app(WalletService::class);
        $ledger = app(LedgerService::class);
        $usageService = app(UsageService::class);
        $settings = app(SettingsRepository::class);
        $topupService = app(TopupService::class);
        $wallet = $wallets->findOrCreate((int) $user->id);
        $balances = $ledger->balances((int) $user->id);
        $decimals = $settings->int('currency.decimals', 2);
        $symbol = $settings->get('currency.symbol', '🪙');

        $servers = Server::query()->where('owner_id', $user->id)->get()->map(function (Server $server) use ($usageService): array {
            $state = BillingState::query()->where('server_id', $server->id)->first();
            $usage = $usageService->latest($server, null, $state?->status);

            return [
                'server' => $server,
                'state' => $state,
                'usage' => $usage,
                'hourly' => is_array($usage) && ($usage['available'] ?? false) ? (int) ($usage['hourly'] ?? 0) : null,
                'daily' => is_array($usage) && ($usage['available'] ?? false) ? (int) ($usage['daily'] ?? 0) : null,
            ];
        });

        return [
            'wallet' => $wallet,
            'balances' => $balances,
            'bonusLots' => BonusGrant::query()->where('user_id', $user->id)->where('remaining_micros', '>', 0)->orderBy('expires_at')->get(),
            'claims' => Claim::query()->where('user_id', $user->id)->where('remaining_micros', '>', 0)->orderBy('id')->get(),
            'topups' => TopupRequest::query()->where('user_id', $user->id)->whereIn('status', ['pending', 'approved', 'rejected', 'cancelled', 'reversed'])->orderByDesc('id')->limit(10)->get(),
            'servers' => $servers,
            'currencyName' => $settings->get('currency.name', 'Coins'),
            'currencySymbol' => $symbol,
            'maintenance' => $settings->bool('billing.maintenance', false),
            'transfersEnabled' => $settings->bool('transfers.enabled', true),
            'formatRequestAmount' => fn (TopupRequest $request): string => $topupService->formatCoins($request->requestedMicros()),
            'methodLabel' => fn (?string $key): string => $topupService->methodLabel($key),
            'format' => fn (int $micros): string => Micros::format($micros, $decimals) . ' ' . $symbol,
        ];
    }
}
