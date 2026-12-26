<?php

namespace CoinSystem\Filament\Admin\Pages;

use CoinSystem\Filament\Concerns\EnglishOnly;

use CoinSystem\Filament\Admin\Concerns\CoinAdminPage;
use CoinSystem\Models\AuditLog;
use CoinSystem\Models\BillingGap;
use CoinSystem\Models\BillingRun;
use CoinSystem\Models\UpdateBackup;
use CoinSystem\Services\Audit\AuditLogger;
use CoinSystem\Services\Ledger\LedgerService;
use CoinSystem\Services\Settings\SettingsRepository;
use CoinSystem\Support\Permissions;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

class CoinHealth extends Page
{
    use EnglishOnly;

    use CoinAdminPage;

    protected static string|\BackedEnum|null $navigationIcon = 'tabler-heartbeat';

    protected static ?string $navigationLabel = 'Health & Audit';

    protected static ?string $title = 'Coin-System Health & Audit';

    protected static ?string $slug = 'coin-system/health';

    protected static string|\UnitEnum|null $navigationGroup = 'Coin-System';

    protected static ?int $navigationSort = 9;

    protected string $view = 'coin-system::admin.health';

    protected static function coinPermission(): string
    {
        return Permissions::HEALTH_VIEW;
    }

    private function authorizeOperate(): void
    {
        abort_unless(Permissions::allows(auth()->user(), Permissions::HEALTH_OPERATE), 403, 'Insufficient permissions.');
    }

    private function authorizeBillingSettings(): void
    {
        abort_unless(Permissions::allows(auth()->user(), Permissions::SETTINGS_UPDATE_BILLING), 403, 'Insufficient permissions.');
    }

    public function runReconcile(): void
    {
        $this->authorizeOperate();
        Artisan::call('coin:reconcile');
        Notification::make()->success()->title('Reconciliation completed successfully.')->body(trim(Artisan::output()))->send();
    }

    public function runBilling(): void
    {
        $this->authorizeOperate();
        Artisan::call('coin:bill');
        Notification::make()->success()->title('Billing run completed successfully.')->body(trim(Artisan::output()))->send();
    }

    public function runSample(): void
    {
        $this->authorizeOperate();
        Artisan::call('coin:sample');
        Notification::make()->success()->title('Usage sample collected successfully.')->body(trim(Artisan::output()))->send();
    }

    public function runEnforce(): void
    {
        $this->authorizeOperate();
        Artisan::call('coin:enforce');
        Notification::make()->success()->title('Enforcement completed successfully.')->body(trim(Artisan::output()))->send();
    }

    public function togglePause(SettingsRepository $settings, AuditLogger $audit): void
    {
        $this->authorizeBillingSettings();
        $paused = $settings->bool('billing.paused', false);
        $settings->set('billing.paused', ! $paused, 'bool', auth()->id());
        $audit->log('billing.pause_toggle', 'global', null, ['paused' => $paused], ['paused' => ! $paused], $paused ? 'Billing resumed' : 'Billing paused', auth()->id(), 'admin');
        Notification::make()->success()->title($paused ? 'Billing resumed successfully.' : 'Billing paused successfully.')->send();
    }

    protected function getViewData(): array
    {
        $state = DB::table('coin_plugin_state')->where('id', 1)->first();
        $reconcile = app(LedgerService::class)->reconcile();
        $dbSize = DB::selectOne('SELECT ROUND(SUM(data_length + index_length) / 1024 / 1024, 1) AS mb FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE ?', ['coin\_%']);
        $lastBackup = UpdateBackup::query()->latest('id')->first();
        $lastSample = null;
        $samplesFiveMinutes = 0;

        if (DB::getSchemaBuilder()->hasTable('coin_usage_samples')) {
            $lastSample = DB::table('coin_usage_samples')->max('measured_at');
            $samplesFiveMinutes = DB::table('coin_usage_samples')
                ->where('measured_at', '>=', now('UTC')->subMinutes(5))
                ->count();
        }

        return [
            'state' => $state,
            'lastRun' => BillingRun::query()->latest('id')->first(),
            'lastSample' => $lastSample,
            'samplesFiveMinutes' => $samplesFiveMinutes,
            'queue' => DB::table('jobs')->count(),
            'failed' => DB::table('failed_jobs')->count(),
            'gaps' => BillingGap::query()->whereNull('resolved_at')->count(),
            'noUsageGaps' => BillingGap::query()->whereNull('resolved_at')->where('reason', 'no_usage_data')->count(),
            'reconcile' => $reconcile,
            'dbSize' => $dbSize?->mb ?? 0,
            'lastBackup' => $lastBackup,
            'audit' => AuditLog::query()->orderByDesc('id')->limit(100)->get(),
            'paused' => app(SettingsRepository::class)->bool('billing.paused', false),
            'billingEnabled' => app(SettingsRepository::class)->bool('billing.enabled', false),
            'canOperate' => Permissions::allows(auth()->user(), Permissions::HEALTH_OPERATE),
            'canManageBilling' => Permissions::allows(auth()->user(), Permissions::SETTINGS_UPDATE_BILLING),
        ];
    }
}
