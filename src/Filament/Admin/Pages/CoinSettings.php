<?php

namespace CoinSystem\Filament\Admin\Pages;

use CoinSystem\Filament\Concerns\EnglishOnly;

use CoinSystem\Filament\Admin\Concerns\CoinAdminPage;
use CoinSystem\Models\BillingState;
use CoinSystem\Services\Audit\AuditLogger;
use CoinSystem\Services\Settings\SettingsRepository;
use CoinSystem\Services\Topups\TopupService;
use CoinSystem\Support\Micros;
use CoinSystem\Support\SafeText;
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
    public bool $billingEnabled = true;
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
    public string $topupCurrencySymbol = '€';
    public string $topupMinEur = '5';
    public string $topupMaxEur = '1000';
    public string $rateCoinsPerEur = '100';
    public string $topupInstructions = '';
    public string $discordUrl = '';

    public function mount(): void
    {
        $settings = app(SettingsRepository::class);
        $this->currencyName = (string) $settings->get('currency.name', 'Coins');
        $this->currencySymbol = (string) $settings->get('currency.symbol', '🪙');
        $this->currencyDecimals = (string) $settings->int('currency.decimals', 2);
        $this->billingEnabled = $settings->bool('billing.enabled', true);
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
        $this->topupCurrencySymbol = (string) $settings->get('topup.currency_symbol', '€');
        $this->topupMinEur = (string) ($settings->int('topup.min_eur_cents', 500) / 100);
        $this->topupMaxEur = (string) ($settings->int('topup.max_eur_cents', 100000) / 100);
        $this->rateCoinsPerEur = (string) ($settings->int('topup.rate_micros_per_eur_cent', 1000000) * 100 / Micros::PER_COIN);
        $this->topupInstructions = (string) $settings->get('topup.instructions', '');
        $this->discordUrl = (string) $settings->get('topup.discord_url', '');
    }

    public function save(AuditLogger $audit): void
    {
        $this->topupCurrencySymbol = trim($this->topupCurrencySymbol);

        $this->validate([
            'minimumTransfer' => ['required', 'string', 'regex:/^\d+(?:[.,]\d{1,6})?$/'],
            'topupCurrencySymbol' => ['required', 'string', 'max:16', 'not_regex:/[\x00-\x1F\x7F]/'],
        ], [
            'minimumTransfer.required' => 'Enter a minimum transfer amount. Use 0 to disable the minimum.',
            'minimumTransfer.regex' => 'Use a positive coin amount with up to 6 decimal places. Use 0 to disable the minimum.',
            'topupCurrencySymbol.required' => 'Enter a top-up currency symbol.',
            'topupCurrencySymbol.max' => 'Use at most 16 characters for the top-up currency symbol.',
            'topupCurrencySymbol.not_regex' => 'The top-up currency symbol must not contain line breaks or control characters.',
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
            'topup.currency_symbol' => $this->topupCurrencySymbol,
            'topup.min_eur_cents' => max(1, (int) round(((float) $this->topupMinEur) * 100)),
            'topup.max_eur_cents' => max(1, (int) round(((float) $this->topupMaxEur) * 100)),
            'topup.rate_micros_per_eur_cent' => max(1, (int) round(((float) $this->rateCoinsPerEur) * Micros::PER_COIN / 100)),
            'topup.instructions' => $this->topupInstructions,
            'topup.discord_url' => $this->discordUrl,
        ];

        try {
            DB::transaction(function () use ($settings, $values, $audit, $before, $autoDeleteMinutes): void {
                $settings->setMany($values, auth()->id());
                $this->syncDeletionDeadlines($autoDeleteMinutes);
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
        return [
            'instructionsHtml' => SafeText::linkify($this->topupInstructions !== '' ? $this->topupInstructions : TopupService::DEFAULT_INSTRUCTIONS),
        ];
    }
}
