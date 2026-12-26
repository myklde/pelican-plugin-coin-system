<?php

namespace CoinSystem\Filament\Admin\Pages;

use CoinSystem\Filament\Concerns\EnglishOnly;

use App\Models\Server;
use CoinSystem\Filament\Admin\Concerns\CoinAdminPage;
use CoinSystem\Models\ServerTariff;
use CoinSystem\Models\Tariff;
use CoinSystem\Models\TariffPrice;
use CoinSystem\Services\Audit\AuditLogger;
use CoinSystem\Services\Settings\SettingsRepository;
use CoinSystem\Support\CoinPrice;
use CoinSystem\Support\Permissions;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use InvalidArgumentException;

class CoinPricing extends Page
{
    use EnglishOnly;

    use CoinAdminPage;

    protected static string|\BackedEnum|null $navigationIcon = 'tabler-currency-dollar';

    protected static ?string $navigationLabel = 'Pricing & Tariffs';

    protected static ?string $title = 'Pricing & Server Tariffs';

    protected static ?string $slug = 'coin-system/pricing';

    protected static string|\UnitEnum|null $navigationGroup = 'Coin-System';

    protected static ?int $navigationSort = 5;

    protected string $view = 'coin-system::admin.pricing';

    protected static function coinPermission(): string
    {
        return Permissions::PRICING_VIEW;
    }

    private function authorizeUpdate(): void
    {
        abort_unless(Permissions::allows(auth()->user(), Permissions::PRICING_UPDATE), 403, 'Insufficient permissions.');
    }

    public string $tariffId = '';

    public string $memory = '';

    public string $cpu = '';

    public string $disk = '';

    public string $newTariffName = '';

    public string $serverId = '';

    public string $assignTariffId = '';

    public function mount(): void
    {
        $tariff = Tariff::default();
        if ($tariff) {
            $this->fillPriceInputs($tariff);
        }
    }

    public function selectTariff(int $id): void
    {
        $tariff = Tariff::query()->find($id);
        if ($tariff) {
            $this->fillPriceInputs($tariff);
        }
    }

    private function fillPriceInputs(Tariff $tariff): void
    {
        $this->tariffId = (string) $tariff->id;
        $this->memory = CoinPrice::toCoins($this->pricePico($tariff, 'memory'));
        $this->cpu = CoinPrice::toCoins($this->pricePico($tariff, 'cpu'));
        $this->disk = CoinPrice::toCoins($this->pricePico($tariff, 'disk'));
    }

    private function pricePico(Tariff|TariffPrice $model, string $component): int
    {
        $pico = $model->getAttribute($component . '_price_pico');

        if ($pico !== null && (int) $pico > 0) {
            return (int) $pico;
        }

        return CoinPrice::fromMicros((int) $model->getAttribute($component . '_price_micros'));
    }

    /**
     * Parse a Coin input into exact integer micro-coins.
     *
     * @throws InvalidArgumentException
     */
    private function priceFromInput(string $value, string $label): int
    {
        $raw = trim($value);

        if ($raw === '') {
            return 0;
        }

        if (str_starts_with($raw, '-')) {
            throw new InvalidArgumentException($label . ' price cannot be negative.');
        }

        try {
            return max(0, CoinPrice::parse($raw));
        } catch (InvalidArgumentException) {
            throw new InvalidArgumentException(
                $label . ' price must be a number with at most ' . CoinPrice::MAX_DECIMALS . ' decimal places.'
            );
        }
    }

    public function savePrices(): void
    {
        $this->authorizeUpdate();
        $tariff = Tariff::query()->find((int) $this->tariffId);
        if (! $tariff) {
            Notification::make()->danger()->title('Tariff not found')->send();

            return;
        }

        try {
            $memoryPico = $this->priceFromInput($this->memory, 'RAM');
            $cpuPico = $this->priceFromInput($this->cpu, 'CPU');
            $diskPico = $this->priceFromInput($this->disk, 'SSD');
        } catch (InvalidArgumentException $exception) {
            Notification::make()->danger()->title('Invalid price')->body($exception->getMessage())->send();

            return;
        }

        $before = [
            'memory' => $tariff->memory_price_micros,
            'cpu' => $tariff->cpu_price_micros,
            'disk' => $tariff->disk_price_micros,
            'memory_pico' => $this->pricePico($tariff, 'memory'),
            'cpu_pico' => $this->pricePico($tariff, 'cpu'),
            'disk_pico' => $this->pricePico($tariff, 'disk'),
        ];
        $tariff->forceFill([
            'memory_price_pico' => $memoryPico,
            'cpu_price_pico' => $cpuPico,
            'disk_price_pico' => $diskPico,
            'memory_price_micros' => CoinPrice::toMicros($memoryPico),
            'cpu_price_micros' => CoinPrice::toMicros($cpuPico),
            'disk_price_micros' => CoinPrice::toMicros($diskPico),
        ])->save();

        TariffPrice::query()->updateOrCreate(
            ['tariff_id' => $tariff->id, 'effective_from' => now('UTC')->startOfMinute()],
            [
                'memory_price_pico' => $tariff->memory_price_pico,
                'cpu_price_pico' => $tariff->cpu_price_pico,
                'disk_price_pico' => $tariff->disk_price_pico,
                'memory_price_micros' => $tariff->memory_price_micros,
                'cpu_price_micros' => $tariff->cpu_price_micros,
                'disk_price_micros' => $tariff->disk_price_micros,
                'note' => 'Panel price update',
                'created_by' => auth()->id(),
                'created_at' => now('UTC'),
            ]
        );

        app(AuditLogger::class)->log('pricing.update', 'coin_tariff', (int) $tariff->id, $before, [
            'memory' => $tariff->memory_price_micros,
            'cpu' => $tariff->cpu_price_micros,
            'disk' => $tariff->disk_price_micros,
            'memory_pico' => $tariff->memory_price_pico,
            'cpu_pico' => $tariff->cpu_price_pico,
            'disk_pico' => $tariff->disk_price_pico,
        ], 'Price update', auth()->id(), 'admin');
        $this->fillPriceInputs($tariff->refresh());
        Notification::make()->success()->title('Prices saved successfully.')->send();
    }

    public function createTariff(): void
    {
        $this->authorizeUpdate();
        $name = trim($this->newTariffName);
        if ($name === '') {
            Notification::make()->danger()->title('Name required')->send();

            return;
        }

        $tariff = Tariff::query()->create(['name' => $name, 'enabled' => true, 'created_by' => auth()->id()]);
        app(AuditLogger::class)->log('pricing.tariff_created', 'coin_tariff', (int) $tariff->id, [], ['name' => $name], 'Tariff created', auth()->id(), 'admin');
        $this->reset('newTariffName');
        Notification::make()->success()->title('Tariff created successfully.')->send();
    }

    public function assignTariff(): void
    {
        $this->authorizeUpdate();
        $server = Server::query()->find((int) $this->serverId);
        $tariff = Tariff::query()->find((int) $this->assignTariffId);

        if (! $server || ! $tariff) {
            Notification::make()->danger()->title('Server or tariff not found')->send();

            return;
        }

        ServerTariff::query()->updateOrCreate(['server_id' => $server->id], ['tariff_id' => $tariff->id, 'set_by' => auth()->id(), 'set_at' => now('UTC')]);
        app(AuditLogger::class)->log('pricing.tariff_assigned', 'server', (int) $server->id, [], ['tariff_id' => $tariff->id], 'Tariff assignment', auth()->id(), 'admin');
        Notification::make()->success()->title('Tariff assigned successfully.')->send();
    }

    public function removeTariff(): void
    {
        $this->authorizeUpdate();
        $server = Server::query()->find((int) $this->serverId);
        if ($server) {
            ServerTariff::query()->where('server_id', $server->id)->delete();
            app(AuditLogger::class)->log('pricing.tariff_unassigned', 'server', (int) $server->id, [], [], 'Default tariff', auth()->id(), 'admin');
            Notification::make()->success()->title('Default tariff activated successfully.')->send();
        }
    }

    protected function getViewData(): array
    {
        $settings = app(SettingsRepository::class);
        $symbol = (string) $settings->get('currency.symbol', '🪙');

        return [
            'tariffs' => Tariff::query()->orderByDesc('is_default')->orderBy('name')->get(),
            'prices' => TariffPrice::query()->with('tariff')->orderByDesc('effective_from')->limit(50)->get(),
            'servers' => Server::query()->orderBy('name')->get(['id', 'name']),
            'overrides' => ServerTariff::query()->with(['tariff'])->get(),
            'symbol' => $symbol,
            // Price history keeps up to 10 decimals: 20 uC is 0.00002 coins.
            'pricePico' => fn (TariffPrice $price, string $component): int => $this->pricePico($price, $component),
            'formatPrice' => fn (int $pico): string => CoinPrice::formatCoins($pico, 2, CoinPrice::MAX_DECIMALS) . ' ' . $symbol,
            'canUpdate' => Permissions::allows(auth()->user(), Permissions::PRICING_UPDATE),
        ];
    }
}
