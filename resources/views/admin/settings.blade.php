<x-filament-panels::page>
    @include('coin-system::partials.admin-ui')

    <x-filament::section>
        <x-slot name="heading">System status</x-slot>
        <x-slot name="description">Billing is disabled by default. Enabling billing starts automatic server charges and payment suspension logic. Manual top-up requests and transfers stay available while billing is disabled.</x-slot>

        <div class="coin-admin-grid">
            <div class="coin-admin-card {{ $billingEnabled ? 'coin-admin-card--accent' : 'coin-admin-card--danger' }}">
                <div class="coin-admin-kicker">Server billing</div>
                <div class="coin-admin-value">{{ $billingEnabled ? 'Enabled' : 'Disabled' }}</div>
                <p>{{ $billingEnabled ? 'Automatic server charges and suspension rules are active.' : 'No server charges or suspensions will run until you enable billing.' }}</p>
                <label class="coin-admin-inline" style="margin-top:.75rem;font-size:.85rem;"><input type="checkbox" wire:model="billingEnabled" @disabled(! $canUpdateBilling)> Enable billing</label>
            </div>
            <div class="coin-admin-card">
                <div class="coin-admin-kicker">Billing state</div>
                <div class="coin-admin-value">{{ ! $billingEnabled ? 'Disabled' : ($paused || $maintenance ? 'Paused' : 'Running') }}</div>
                <p>Paused or maintenance mode advances cursors without charging.</p>
                <div class="coin-admin-inline" style="margin-top:.75rem;font-size:.85rem;">
                    <label><input type="checkbox" wire:model="maintenance" @disabled(! $canUpdateBilling)> Maintenance mode</label>
                    <label><input type="checkbox" wire:model="paused" @disabled(! $canUpdateBilling)> Pause billing</label>
                    <label><input type="checkbox" wire:model="autoUnlockEnabled" @disabled(! $canUpdateBilling)> Auto-unlock after credit</label>
                </div>
            </div>
            <div class="coin-admin-card">
                <div class="coin-admin-kicker">User transfers</div>
                <div class="coin-admin-value">{{ $transfersEnabled ? 'Allowed' : 'Blocked' }}</div>
                <p>Per-wallet blocks still apply. Disabling here blocks every transfer.</p>
                <label class="coin-admin-inline" style="margin-top:.75rem;font-size:.85rem;"><input type="checkbox" wire:model="transfersEnabled" @disabled(! $canUpdateGeneral)> Enable transfers</label>
            </div>
            <div class="coin-admin-card">
                <div class="coin-admin-kicker">Signup credit</div>
                <div class="coin-admin-value">{{ $signupEnabled ? 'Enabled' : 'Disabled' }}</div>
                <p>Only users created after activation receive the configured amount.</p>
                <label class="coin-admin-inline" style="margin-top:.75rem;font-size:.85rem;"><input type="checkbox" wire:model="signupEnabled" @disabled(! $canUpdateGeneral)> Enable signup credit</label>
            </div>
        </div>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">User transfers</x-slot>
        <x-slot name="description">Controls user-to-user coin transfers. The minimum applies to each individual transfer and is checked on the server before any coins are debited.</x-slot>
        <div class="coin-admin-grid">
            <label class="coin-admin-field">
                <span>Enable transfers</span>
                <span class="coin-admin-inline"><input type="checkbox" wire:model="transfersEnabled" @disabled(! $canUpdateGeneral)> Allow users to transfer coins</span>
                <small>Per-wallet blocks and frozen wallets still apply.</small>
            </label>
            <label class="coin-admin-field">
                <span>Minimum Coin Transfer Amount</span>
                <input class="coin-admin-input" type="text" inputmode="decimal" wire:model="minimumTransfer" placeholder="0" @disabled(! $canUpdateGeneral)>
                <small>Minimum amount of coins required for a user-to-user transfer. Use 0 to disable the minimum.</small>
                @error('minimumTransfer')
                    <small style="display:block;color:rgb(239,68,68);margin-top:.3rem;">{{ $message }}</small>
                @enderror
            </label>
        </div>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Currency</x-slot>
        <x-slot name="description">Controls how coin amounts are displayed. Billing always keeps full internal precision.</x-slot>
        <div class="coin-admin-grid">
            <label class="coin-admin-field"><span>Currency name</span><input class="coin-admin-input" type="text" wire:model="currencyName" @disabled(! $canUpdateGeneral)><small>Shown in wallet and cost labels.</small></label>
            <label class="coin-admin-field"><span>Symbol</span><input class="coin-admin-input" type="text" wire:model="currencySymbol" @disabled(! $canUpdateGeneral)><small>Short suffix after amounts.</small></label>
            <label class="coin-admin-field"><span>Decimal places</span><input class="coin-admin-input" type="number" min="0" max="6" wire:model="currencyDecimals" @disabled(! $canUpdateGeneral)><small>0-6; billing always keeps full internal precision.</small></label>
            <label class="coin-admin-field"><span>Signup credit (coins)</span><input class="coin-admin-input" type="text" wire:model="signupAmount" @disabled(! $canUpdateGeneral)><small>Credited once to new users when enabled.</small></label>
        </div>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Billing &amp; safety thresholds</x-slot>
        <x-slot name="description">These values control warnings, payment suspension, grace, auto-delete and catch-up. All durations are entered in minutes. They only take effect when billing is enabled.</x-slot>
        <div class="coin-admin-grid">
            <label class="coin-admin-field"><span>Grace period (minutes)</span><input class="coin-admin-input" type="number" min="0" wire:model="graceMinutes" @disabled(! $canUpdateBilling)><small>0 disables grace. During grace the server is not suspended immediately.</small></label>
            <label class="coin-admin-field"><span>Auto-delete (minutes)</span><input class="coin-admin-input" type="number" min="0" wire:model="autoDeleteMinutes" @disabled(! $canUpdateBilling)><small>0 disables deletion. Applies only to payment-suspended servers.</small></label>
            <label class="coin-admin-field"><span>Low-balance warning (minutes)</span><input class="coin-admin-input" type="number" min="1" wire:model="warningMinutes" @disabled(! $canUpdateBilling)><small>Send a warning when the current actual-usage runway is below this many minutes.</small></label>
            <label class="coin-admin-field"><span>Pre-suspension warning (minutes)</span><input class="coin-admin-input" type="number" min="1" wire:model="preSuspendMinutes" @disabled(! $canUpdateBilling)><small>Second, more urgent warning before suspension.</small></label>
            <label class="coin-admin-field"><span>Unlock minimum (coins)</span><input class="coin-admin-input" type="text" wire:model="unlockMin" @disabled(! $canUpdateBilling)><small>Manual unlock requires at least this available balance.</small></label>
            <label class="coin-admin-field"><span>Catch-up limit (minutes)</span><input class="coin-admin-input" type="number" min="1" wire:model="catchUpMinutes" @disabled(! $canUpdateBilling)><small>Older minutes become a visible gap instead of an unlimited catch-up.</small></label>
            <label class="coin-admin-field"><span>Auto-unlock minimum runway (minutes)</span><input class="coin-admin-input" type="number" min="0" wire:model="autoUnlockMinutes" @disabled(! $canUpdateBilling)><small>Estimated cost for this many minutes must be covered before an automatic payment unlock.</small></label>
        </div>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Manual top-up requests</x-slot>
        <x-slot name="description">Manual top-up requests are always available. Users request a coin quantity and an optional message; administrators review each request and credit coins manually. No payment credentials are collected.</x-slot>
        <div class="coin-admin-grid">
            <label class="coin-admin-field">
                <span>Support link (optional)</span>
                <input class="coin-admin-input" type="text" wire:model="topupSupportUrl" placeholder="https://discord.gg/example" maxlength="500" @disabled(! $canUpdateGeneral)>
                <small>Shown on the top-up page as an optional support link. Leave empty to hide it.</small>
                @error('topupSupportUrl')
                    <small style="display:block;color:rgb(239,68,68);margin-top:.3rem;">{{ $message }}</small>
                @enderror
            </label>
            <label class="coin-admin-field">
                <span>Top-up Information</span>
                <textarea class="coin-admin-input" rows="4" maxlength="2000" wire:model="topupInformation" style="min-height:6rem;resize:vertical;" @disabled(! $canUpdateGeneral)></textarea>
                <small>Optional information displayed to users on the Top-up page.</small>
                @error('topupInformation')
                    <small style="display:block;color:rgb(239,68,68);margin-top:.3rem;">{{ $message }}</small>
                @enderror
            </label>
        </div>
    </x-filament::section>

    @if($canUpdateGeneral || $canUpdateBilling)
        <div class="coin-admin-actions">
            <button type="button" wire:click="save" wire:loading.attr="disabled" wire:loading.class="coin-btn-loading" style="padding:.65rem 1.15rem;border-radius:.55rem;background:rgba(34,197,94,.18);font-weight:700;">Save settings</button>
            <span class="coin-admin-muted" style="align-self:center;">Changes are written to the plugin settings table and audited.</span>
        </div>
    @else
        <div class="coin-admin-card coin-admin-card--warn">
            <p>Read-only access. You do not have permission to change settings.</p>
        </div>
    @endif
</x-filament-panels::page>
