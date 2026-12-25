<?php

namespace CoinSystem\Filament\App\Pages;

use App\Models\Server;
use Carbon\CarbonImmutable;
use CoinSystem\Filament\Concerns\EnglishOnly;
use CoinSystem\Models\BillingState;
use CoinSystem\Services\Billing\PricingService;
use CoinSystem\Services\Billing\UsagePeriodService;
use CoinSystem\Services\Settings\SettingsRepository;
use CoinSystem\Support\Micros;
use CoinSystem\Support\UsageFormat;
use Filament\Pages\Page;

class CostCalculator extends Page
{
    use EnglishOnly;

    protected static string|\BackedEnum|null $navigationIcon = 'tabler-calculator';

    protected static ?string $navigationLabel = 'Usage Cost Calculator';

    protected static ?string $title = 'Actual Usage Cost Calculator';

    protected static ?string $slug = 'coin-calculator';

    protected string $view = 'coin-system::cost-calculator';

    public string $serverId = '';

    public int $memory = 512;

    public float $cpu = 100.0;

    public int $disk = 3072;

    public static function canAccess(): bool
    {
        return auth()->check();
    }

    public function mount(): void
    {
        $server = Server::query()->where('owner_id', auth()->id())->orderBy('name')->first();
        $this->serverId = $server ? (string) $server->id : '';
    }

    public function updatedServerId(): void
    {
        // Re-render with the selected server's actual usage.
    }

    protected function getViewData(): array
    {
        $settings = app(SettingsRepository::class);
        $servers = Server::query()
            ->where('owner_id', auth()->id())
            ->orderBy('name')
            ->get(['id', 'name', 'uuid']);

        $selected = $servers->firstWhere('id', (int) $this->serverId) ?? $servers->first();
        $this->serverId = $selected ? (string) $selected->id : '';

        $state = $selected ? BillingState::query()->where('server_id', $selected->id)->first() : null;
        $billingStatus = $state?->status ?? 'active';
        $now = CarbonImmutable::now('UTC');
        $minuteStart = $now->copy()->startOfMinute();

        $periods = [];

        if ($selected) {
            $usage = app(UsagePeriodService::class);
            $periods = [
                'minute' => [
                    'label' => 'Cost / minute',
                    'window' => 'Previous UTC minute',
                    'summary' => $usage->summarize($selected, $minuteStart->copy()->subMinute(), $minuteStart, $billingStatus),
                ],
                'hour' => [
                    'label' => 'Cost / hour',
                    'window' => 'Last 60 complete minutes',
                    'summary' => $usage->summarize($selected, $minuteStart->copy()->subMinutes(60), $minuteStart, $billingStatus),
                ],
                'day' => [
                    'label' => 'Cost / day',
                    'window' => 'Last 24 complete hours',
                    'summary' => $usage->summarize($selected, $minuteStart->copy()->subDay(), $minuteStart, $billingStatus),
                ],
            ];
        }

        $pricing = app(PricingService::class);
        $tariff = $selected ? $pricing->tariffFor((int) $selected->id) : null;
        $price = $tariff ? $pricing->priceFor($tariff, $now) : null;
        $quote = $pricing->quoteForMilliPercent(
            max(0, $this->memory),
            max(0, (int) round($this->cpu * 1000)),
            max(0, $this->disk),
            $tariff,
            $price
        );

        $format = fn (int $micros): string => Micros::format($micros, $settings->int('currency.decimals', 2)) . ' ' . $settings->get('currency.symbol', '🪙');

        return [
            'servers' => $servers,
            'selectedServer' => $selected,
            'periods' => $periods,
            'quote' => $quote,
            'hourly' => $pricing->hourlyFromQuote($quote),
            'daily' => $pricing->dailyFromQuote($quote),
            'format' => $format,
            'formatCpu' => fn (int $milli): string => UsageFormat::cpuPercent($milli),
            'formatBytes' => fn (int $bytes): string => UsageFormat::bytes($bytes),
        ];
    }
}
