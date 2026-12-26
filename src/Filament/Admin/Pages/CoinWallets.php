<?php

namespace CoinSystem\Filament\Admin\Pages;

use CoinSystem\Filament\Concerns\EnglishOnly;

use App\Models\User;
use CoinSystem\Filament\Admin\Concerns\CoinAdminPage;
use CoinSystem\Models\Claim;
use CoinSystem\Models\Exclusion;
use CoinSystem\Models\Wallet;
use CoinSystem\Services\Audit\AuditLogger;
use CoinSystem\Services\Billing\SuspensionManager;
use CoinSystem\Services\Ledger\InsufficientFundsException;
use CoinSystem\Services\Ledger\LedgerService;
use CoinSystem\Services\Notifications\NotificationService;
use CoinSystem\Support\Micros;
use CoinSystem\Support\Permissions;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class CoinWallets extends Page
{
    use EnglishOnly;

    use CoinAdminPage;

    protected static string|\BackedEnum|null $navigationIcon = 'tabler-wallet';

    protected static ?string $navigationLabel = 'Wallets';

    protected static ?string $title = 'Coin Wallets';

    protected static ?string $slug = 'coin-system/wallets';

    protected static string|\UnitEnum|null $navigationGroup = 'Coin-System';

    protected static ?int $navigationSort = 2;

    protected string $view = 'coin-system::admin.wallets';

    protected static function coinPermission(): string
    {
        return Permissions::WALLET_VIEW_LIST;
    }

    private function authorizeWallet(string $permission): void
    {
        abort_unless(Permissions::allows(auth()->user(), $permission), 403, 'Insufficient permissions.');
    }

    public string $search = '';

    public ?int $selectedId = null;

    public string $amount = '';

    public string $reason = '';

    public string $bonusAmount = '';

    public string $bonusExpires = '';

    public function select(int $walletId): void
    {
        $this->authorizeWallet(Permissions::WALLET_VIEW);
        $this->selectedId = $walletId;
    }

    public function credit(): void
    {
        $this->authorizeWallet(Permissions::WALLET_CREDIT);
        $this->adjust(false);
    }

    public function debit(): void
    {
        $this->authorizeWallet(Permissions::WALLET_DEBIT);
        $this->adjust(true);
    }

    private function adjust(bool $debit): void
    {
        $wallet = $this->selectedWallet();

        if (! $wallet) {
            Notification::make()->danger()->title('No wallet selected')->send();

            return;
        }

        if (trim($this->reason) === '') {
            Notification::make()->danger()->title('Reason required')->send();

            return;
        }

        $amount = abs(Micros::parse($this->amount));

        if ($amount <= 0) {
            Notification::make()->danger()->title('Amount must be positive')->send();

            return;
        }

        try {
            $ledger = app(LedgerService::class);
            $before = ['regular' => (int) $wallet->regular_micros, 'bonus' => (int) $wallet->bonus_micros];
            $tx = $debit
                ? $ledger->debit((int) $wallet->user_id, $amount, 'admin_adjust', 'admin_adjust:' . \Illuminate\Support\Str::uuid(), ['actor_id' => auth()->id(), 'actor_kind' => 'admin', 'meta' => ['reason' => $this->reason]])
                : $ledger->credit((int) $wallet->user_id, $amount, 'admin_adjust', 'admin_adjust:' . \Illuminate\Support\Str::uuid(), ['actor_id' => auth()->id(), 'actor_kind' => 'admin', 'meta' => ['reason' => $this->reason]]);

            $wallet->refresh();
            app(AuditLogger::class)->log($debit ? 'wallet.debit' : 'wallet.credit', 'coin_wallet', (int) $wallet->id, $before, ['regular' => (int) $wallet->regular_micros, 'bonus' => (int) $wallet->bonus_micros, 'tx_id' => $tx->id], $this->reason, auth()->id(), 'admin');

            if (! $debit) {
                app(NotificationService::class)->toUser($wallet->user_id, 'coin_credit', 'Coins credited', Micros::format($amount) . ' coins were credited to your wallet.', 'admin_credit:' . $tx->id);
            }

            $this->reset('amount', 'reason');
            Notification::make()->success()->title($debit ? 'Coins debited successfully.' : 'Coins credited successfully.')->send();
        } catch (InsufficientFundsException $exception) {
            Notification::make()->danger()->title('Insufficient balance')->body('Available: ' . Micros::format($exception->availableMicros))->send();
        } catch (\Throwable $exception) {
            Notification::make()->danger()->title('Booking failed')->body($exception->getMessage())->send();
        }
    }

    public function freeze(): void
    {
        $this->authorizeWallet(Permissions::WALLET_FREEZE);
        $wallet = $this->selectedWallet();

        if (! $wallet || trim($this->reason) === '') {
            Notification::make()->danger()->title('Wallet and reason required')->send();

            return;
        }

        $wallet->forceFill(['frozen_at' => now('UTC'), 'frozen_by' => auth()->id(), 'freeze_reason' => $this->reason])->save();
        app(SuspensionManager::class)->freezeWallet($wallet, auth()->id(), $this->reason);
        app(AuditLogger::class)->log('wallet.freeze', 'coin_wallet', (int) $wallet->id, [], ['frozen_at' => now('UTC')->toIso8601String()], $this->reason, auth()->id(), 'admin');
        $this->reset('reason');
        Notification::make()->success()->title('Wallet frozen successfully.')->send();
    }

    public function unfreeze(): void
    {
        $this->authorizeWallet(Permissions::WALLET_FREEZE);
        $wallet = $this->selectedWallet();

        if (! $wallet) {
            return;
        }

        $wallet->forceFill(['frozen_at' => null, 'frozen_by' => null, 'freeze_reason' => null])->save();
        app(SuspensionManager::class)->unfreezeWallet($wallet);
        app(AuditLogger::class)->log('wallet.unfreeze', 'coin_wallet', (int) $wallet->id, [], [], $this->reason ?: 'Admin unfreeze', auth()->id(), 'admin');
        Notification::make()->success()->title('Wallet unfrozen successfully.')->send();
    }

    public function toggleTransfers(): void
    {
        $this->authorizeWallet(Permissions::WALLET_TOGGLE_TRANSFERS);
        $wallet = $this->selectedWallet();

        if (! $wallet || trim($this->reason) === '') {
            Notification::make()->danger()->title('Wallet and reason required')->send();

            return;
        }

        $blocked = $wallet->transfers_blocked_at !== null;
        $wallet->forceFill([
            'transfers_blocked_at' => $blocked ? null : now('UTC'),
            'transfers_blocked_by' => $blocked ? null : auth()->id(),
            'transfers_reason' => $blocked ? null : $this->reason,
        ])->save();
        app(AuditLogger::class)->log($blocked ? 'wallet.transfers_enabled' : 'wallet.transfers_disabled', 'coin_wallet', (int) $wallet->id, [], ['blocked' => ! $blocked], $this->reason, auth()->id(), 'admin');
        $this->reset('reason');
        Notification::make()->success()->title('Transfer settings updated successfully.')->send();
    }

    public function grantBonus(NotificationService $notifications): void
    {
        $this->authorizeWallet(Permissions::WALLET_GRANT_BONUS);
        $wallet = $this->selectedWallet();

        if (! $wallet || trim($this->reason) === '') {
            Notification::make()->danger()->title('Wallet and reason required')->send();

            return;
        }

        $amount = abs(Micros::parse($this->bonusAmount));
        if ($amount <= 0) {
            Notification::make()->danger()->title('Bonus amount must be positive')->send();

            return;
        }

        $expires = $this->bonusExpires !== '' ? \Carbon\CarbonImmutable::parse($this->bonusExpires, 'UTC') : null;
        $tx = app(LedgerService::class)->grantBonus((int) $wallet->user_id, $amount, 'admin_bonus:' . \Illuminate\Support\Str::uuid(), $expires, 'admin', $this->reason, ['actor_id' => auth()->id(), 'actor_kind' => 'admin']);
        app(AuditLogger::class)->log('wallet.bonus_grant', 'coin_wallet', (int) $wallet->id, [], ['amount' => $amount, 'expires_at' => $expires?->toIso8601String(), 'tx_id' => $tx->id], $this->reason, auth()->id(), 'admin');
        $notifications->toUser($wallet->user_id, 'bonus_granted', 'Bonus coins received', Micros::format($amount) . ' Bonus coins were credited.', 'bonus_granted:' . $tx->id);
        $this->reset('bonusAmount', 'bonusExpires', 'reason');
        Notification::make()->success()->title('Bonus granted successfully.')->send();
    }

    public function excludeUser(): void
    {
        $this->authorizeWallet(Permissions::WALLET_EXCLUDE);
        $wallet = $this->selectedWallet();

        if (! $wallet || trim($this->reason) === '') {
            Notification::make()->danger()->title('Wallet and reason required')->send();

            return;
        }

        Exclusion::query()->firstOrCreate(
            ['scope' => 'user', 'target_id' => (int) $wallet->user_id, 'revoked_at' => '1970-01-01 00:00:00'],
            ['reason' => $this->reason, 'created_by' => auth()->id(), 'created_at' => now('UTC')]
        );
        app(AuditLogger::class)->log('billing.exclusion_created', 'user', (int) $wallet->user_id, [], [], $this->reason, auth()->id(), 'admin');
        $this->reset('reason');
        Notification::make()->success()->title('User excluded from billing successfully.')->send();
    }

    private function selectedWallet(): ?Wallet
    {
        return $this->selectedId ? Wallet::query()->find($this->selectedId) : null;
    }

    protected function getViewData(): array
    {
        $settings = app(\CoinSystem\Services\Settings\SettingsRepository::class);
        $wallets = Wallet::query()
            ->with('user')
            ->when($this->search !== '', function ($query): void {
                $query->whereHas('user', fn ($user) => $user->where('username', 'like', '%' . $this->search . '%')->orWhere('email', 'like', '%' . $this->search . '%'));
            })
            ->orderByDesc('updated_at')
            ->limit(50)
            ->get();

        $user = auth()->user();
        $canViewDetail = Permissions::allows($user, Permissions::WALLET_VIEW);
        $selected = $canViewDetail ? $this->selectedWallet()?->load('user') : null;

        return [
            'wallets' => $wallets,
            'selected' => $selected,
            'selectedClaims' => $selected ? Claim::query()->where('user_id', $selected->user_id)->where('remaining_micros', '>', 0)->get() : collect(),
            'format' => fn (int $micros): string => Micros::format($micros, $settings->int('currency.decimals', 2)) . ' ' . $settings->get('currency.symbol', '🪙'),
            'canViewDetail' => $canViewDetail,
            'canCredit' => Permissions::allows($user, Permissions::WALLET_CREDIT),
            'canDebit' => Permissions::allows($user, Permissions::WALLET_DEBIT),
            'canFreeze' => Permissions::allows($user, Permissions::WALLET_FREEZE),
            'canToggleTransfers' => Permissions::allows($user, Permissions::WALLET_TOGGLE_TRANSFERS),
            'canGrantBonus' => Permissions::allows($user, Permissions::WALLET_GRANT_BONUS),
            'canExclude' => Permissions::allows($user, Permissions::WALLET_EXCLUDE),
        ];
    }
}
