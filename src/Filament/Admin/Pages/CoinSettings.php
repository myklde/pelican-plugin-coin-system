<?php

namespace CoinSystem\Filament\Admin\Pages;

use CoinSystem\Filament\Admin\Concerns\CoinAdminPage;
use CoinSystem\Filament\Concerns\EnglishOnly;
use CoinSystem\Models\BillingState;
use CoinSystem\Services\Audit\AuditLogger;
use CoinSystem\Services\Settings\SettingsRepository;
use CoinSystem\Support\Micros;
use CoinSystem\Support\Permissions;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;

class CoinSettings extends Page
{
    use EnglishOnly;
    use CoinAdminPage;

    protected static string|\BackedEnum|null $navigationIcon = 'tabler-settings';

    protected static ?string $navigationLabel = 'Settings';

    protected static ?string $title = 'Coin Settings';

    protected static ?string $slug = 'coin-system/settings';

    protected static string|\UnitEnum|null $navigationGroup = 'Coin-System';

    protected static ?int $navigationSort = 8;

    protected string $view = 'coin-system::admin.settings';

    public string $currencyName = 'Coins';
    public string $currencySymbol = '🪙';
    public string $currencyDecimals = '2';
    public bool $billingEnabled = false;
    public bool $maintenance = false;
    public bool $paused = false;
    public bool $autoUnlockEnabled = true;
    public string $autoUnlockMinutes = '60';
    public bool $transfersEnabled = true;
    public string $minimumTransfer = '0';
    public bool $signupEnabled = true;
    public string $signupAmount = '0';
    public string $graceMinutes = '0';
    public string $autoDeleteMinutes = '0';
    public string $warningMinutes = '1440';
    public string $preSuspendMinutes = '60';
    public string $unlockMin = '0';
    public string $catchUpMinutes = '1440';
    public string $topupSupportUrl = '';
    public string $topupInformation = '';

    protected static function coinPermission(): string
    {
        return Permissions::SETTINGS_VIEW;
    }

    public function mount(): void
    {
        $settings = app(SettingsRepository::class);
        $currency = (array) config('coin-system.currency', []);
        $this->currencyName = (string) $settings->get('currency.name', (string) ($currency['name'] ?? 'Coins'));
        $this->currencySymbol = (string) $settings->get('currency.symbol', (string) ($currency['symbol'] ?? '🪙'));
        $this->currencyDecimals = (string) $settings->int('currency.decimals', (int) ($currency['decimals'] ?? 2));
        $this->billingEnabled = $settings->bool('billing.enabled', false);
        $this->maintenance = $settings->bool('billing.maintenance', false);
        $this->paused = $settings->bool('billing.paused', false);
        $this->autoUnlockEnabled = $settings->bool('billing.auto_unlock_enabled', true);
        $this->autoUnlockMinutes = (string) $settings->int('billing.auto_unlock_minutes', 60);
        $this->transfersEnabled = $settings->bool('transfers.enabled', true);
        $this->minimumTransfer = Micros::toCoins($settings->int('transfers.min_micros', 0));
        $this->signupEnabled = $settings->bool('signup.enabled', true);
        $this->signupAmount = Micros::format($settings->int('signup.amount_micros', 0), 6);
        $this->graceMinutes = (string) $settings->int('billing.grace_minutes', 0);
        $this->autoDeleteMinutes = (string) $settings->int('billing.auto_delete_minutes', 0);
        $this->warningMinutes = (string) $settings->int('billing.warning_minutes', 1440);
        $this->preSuspendMinutes = (string) $settings->int('billing.pre_suspend_minutes', 60);
        $this->unlockMin = Micros::format($settings->int('billing.unlock_min_micros', 0), 6);
        $this->catchUpMinutes = (string) $settings->int('billing.catch_up_minutes', 1440);
        $this->topupSupportUrl = (string) $settings->get('topup.discord_url', '');
        $this->topupInformation = (string) $settings->get('topup.information', '');
    }

    public function save(AuditLogger $audit): void
    {
        $user = auth()->user();
        $canGeneral = Permissions::allows($user, Permissions::SETTINGS_UPDATE_GENERAL);
        $canBilling = Permissions::allows($user, Permissions::SETTINGS_UPDATE_BILLING);

        abort_unless($canGeneral || $canBilling, 403, 'Insufficient permissions.');

        $this->topupSupportUrl = trim($this->topupSupportUrl);
        $this->topupInformation = trim(str_replace("\0", '', $this->topupInformation));

        $this->validate([
            'minimumTransfer' => ['required', 'string', 'regex:/^\d+(?:[.,]\d{1,6})?$/'],
            'topupSupportUrl' => ['nullable', 'string', 'max:500', 'not_regex:/[\x00-\x1F\x7F]/'],
            'topupInformation' => ['nullable', 'string', 'max:2000'],
        ], [
            'minimumTransfer.required' => 'Enter a minimum transfer amount. Use 0 to disable the minimum.',
            'minimumTransfer.regex' => 'Use a positive coin amount with up to 6 decimal places. Use 0 to disable the minimum.',
            'topupSupportUrl.max' => 'Use at most 500 characters for the support link.',
            'topupSupportUrl.not_regex' => 'The support link must not contain line breaks or control characters.',
            'topupInformation.max' => 'Use at most 2000 characters for the top-up information.',
        ]);

        $settings = app(SettingsRepository::class);
        $before = $settings->all();

        $autoDeleteMinutes = max(0, (int) $this->autoDeleteMinutes);
        $minimumTransferMicros = max(0, Micros::parse($this->minimumTransfer));

        $values = [
            'currency.name' => $this->currencyName,
            'currency.symbol' => $this->currencySymbol,
            'currency.decimals' => max(0, min(6, (int) $this->currencyDecimals)),
            'billing.enabled' => $this->billingEnabled,
            'billing.maintenance' => $this->maintenance,
            'billing.paused' => $this->paused,
            'billing.auto_unlock_enabled' => $this->autoUnlockEnabled,
            'billing.auto_unlock_minutes' => max(0, (int) $this->autoUnlockMinutes),
            'transfers.enabled' => $this->transfersEnabled,
            'transfers.min_micros' => $minimumTransferMicros,
            'signup.enabled' => $this->signupEnabled,
            'signup.amount_micros' => abs(Micros::parse($this->signupAmount)),
            'billing.grace_minutes' => max(0, (int) $this->graceMinutes),
            'billing.auto_delete_minutes' => $autoDeleteMinutes,
            'billing.warning_minutes' => max(1, (int) $this->warningMinutes),
            'billing.pre_suspend_minutes' => max(1, (int) $this->preSuspendMinutes),
            'billing.unlock_min_micros' => abs(Micros::parse($this->unlockMin)),
            'billing.catch_up_minutes' => max(1, (int) $this->catchUpMinutes),
            'topup.discord_url' => $this->topupSupportUrl,
            'topup.information' => $this->topupInformation,
        ];

        $changesGeneral = false;
        $changesBilling = false;

        foreach ($values as $key => $newValue) {
            $oldValue = $before[$key] ?? null;
            $changed = match (true) {
                is_bool($newValue) => (bool) filter_var($oldValue, FILTER_VALIDATE_BOOLEAN) !== $newValue,
                is_int($newValue) => (int) $oldValue !== $newValue,
                default => (string) ($oldValue ?? '') !== (string) ($newValue ?? ''),
            };

            if (! $changed) {
                continue;
            }

            if (str_starts_with($key, 'billing.')) {
                $changesBilling = true;
            } else {
                $changesGeneral = true;
            }
        }

        abort_if($changesBilling && ! $canBilling, 403, 'Insufficient permissions to change billing settings.');
        abort_if($changesGeneral && ! $canGeneral, 403, 'Insufficient permissions to change general settings.');

        if (! $changesGeneral && ! $changesBilling) {
            Notification::make()->success()->title('No changes to save.')->send();

            return;
        }

        try {
            DB::transaction(function () use ($settings, $values, $audit, $before, $autoDeleteMinutes, $changesBilling): void {
                $settings->setMany($values, auth()->id());

                if ($changesBilling) {
                    $this->syncDeletionDeadlines($autoDeleteMinutes);
                }

                $audit->log('settings.update', 'global', null, $before, $settings->all(), 'Settings update', auth()->id(), 'admin');
            }, 3);

            Notification::make()->success()->title('Settings saved successfully.')->body('Your Coin-System settings have been updated.')->send();
        } catch (\Throwable $exception) {
            report($exception);
            Notification::make()->danger()->title('Failed to save settings.')->body('The changes were not saved. Please try again.')->send();
        }
    }

    private function syncDeletionDeadlines(int $minutes): void
    {
        BillingState::query()
            ->where('status', 'payment_suspended')
            ->where('suspend_source', 'coin_payment')
            ->whereNotNull('server_id')
            ->chunkById(100, function ($states) use ($minutes): void {
                foreach ($states as $state) {
                    if ($minutes <= 0) {
                        $state->forceFill([
                            'scheduled_delete_at' => null,
                            'delete_pending_since' => null,
                            'delete_attempts' => 0,
                        ])->save();

                        continue;
                    }

                    $start = $state->suspended_at?->copy() ?? now('UTC');
                    $state->forceFill([
                        'scheduled_delete_at' => $start->addMinutes($minutes),
                        'delete_pending_since' => null,
                    ])->save();
                }
            });
    }

    protected function getViewData(): array
    {
        $user = auth()->user();

        return [
            'currencyName' => $this->currencyName,
            'currencySymbol' => $this->currencySymbol,
            'currencyDecimals' => $this->currencyDecimals,
            'canUpdateGeneral' => Permissions::allows($user, Permissions::SETTINGS_UPDATE_GENERAL),
            'canUpdateBilling' => Permissions::allows($user, Permissions::SETTINGS_UPDATE_BILLING),
        ];
    }
}
