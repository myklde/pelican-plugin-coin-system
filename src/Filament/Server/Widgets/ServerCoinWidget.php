<?php

namespace CoinSystem\Filament\Server\Widgets;

use App\Models\Server;
use CoinSystem\Models\BillingCharge;
use CoinSystem\Models\BillingState;
use CoinSystem\Services\Billing\UsageService;
use CoinSystem\Services\Ledger\LedgerService;
use CoinSystem\Services\Settings\SettingsRepository;
use CoinSystem\Support\Countdown;
use CoinSystem\Support\Micros;
use CoinSystem\Support\UsageFormat;
use Filament\Facades\Filament;
use Filament\Widgets\Widget;

class ServerCoinWidget extends Widget
{
    protected string $view = 'coin-system::server-cost-widget';

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    protected static ?int $sort = 1;

    public static function canView(): bool
    {
        return Filament::getTenant() instanceof Server;
    }

    protected function getViewData(): array
    {
        $server = Filament::getTenant();

        if (! $server instanceof Server) {
            return [];
        }

        $state = BillingState::query()->where('server_id', $server->id)->first();
        $usage = app(UsageService::class)->latest($server, null, $state?->status);
        $balance = app(LedgerService::class)->balances((int) $server->owner_id);
        $settings = app(SettingsRepository::class);
        $lastCharge = BillingCharge::query()
            ->where('server_id', $server->id)
            ->orderByDesc('minute_at')
            ->first();

        $quote = is_array($usage) && ($usage['available'] ?? false) ? ($usage['quote'] ?? null) : null;
        $decimals = $settings->int('currency.decimals', 2);
        $symbol = $settings->get('currency.symbol', '🪙');
        $assignedMemoryBytes = UsageFormat::mibToBytes((int) $server->memory);
        $assignedDiskBytes = UsageFormat::mibToBytes((int) $server->disk);

        $cpuLimit = (int) $server->cpu;
        $cpuUsed = (int) ($usage['usage']['cpu_milli_percent_avg'] ?? 0);
        $cpuBarLimit = max(100, $cpuLimit > 0 ? $cpuLimit : 100);
        $deletionEnabled = $settings->int('billing.auto_delete_minutes', 0) > 0;
        $deletion = Countdown::deletion($state, $deletionEnabled);

        return [
            'server' => $server,
            'usage' => $usage,
            'quote' => $quote,
            'hourly' => is_array($usage) ? ($usage['hourly'] ?? null) : null,
            'daily' => is_array($usage) ? ($usage['daily'] ?? null) : null,
            'state' => $state,
            'billingEnabled' => $settings->bool('billing.enabled', false),
            'deletion' => $deletion,
            'balance' => $balance,
            'lastCharge' => $lastCharge,
            'assigned' => [
                'cpu_percent' => $cpuLimit,
                'memory_bytes' => $assignedMemoryBytes,
                'disk_bytes' => $assignedDiskBytes,
            ],
            'bars' => [
                'cpu' => UsageFormat::barPercent($cpuUsed, $cpuBarLimit),
                'memory' => UsageFormat::barPercent((int) ($usage['usage']['memory_bytes_avg'] ?? 0), $assignedMemoryBytes),
                'disk' => UsageFormat::barPercent((int) ($usage['usage']['disk_bytes_avg'] ?? 0), $assignedDiskBytes),
            ],
            'currencyName' => $settings->get('currency.name', 'Coins'),
            'currencySymbol' => $symbol,
            'decimals' => $decimals,
            'format' => fn (int $micros): string => Micros::format($micros, $decimals) . ' ' . $symbol,
            'formatCpu' => fn (int $milli): string => UsageFormat::cpuPercent($milli),
            'formatBytes' => fn (int $bytes): string => UsageFormat::bytes($bytes),
            'age' => fn (int $seconds): string => UsageFormat::age($seconds),
        ];
    }
}
