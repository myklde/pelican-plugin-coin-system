<x-filament-panels::page>
    @include('coin-system::partials.admin-ui')

    <x-filament::section>
        <x-slot name="heading">System status</x-slot>
        <x-slot name="description">These switches control the plugin, billing and user transfers. Changes are audited when you save.</x-slot>

        <div class="coin-admin-grid">
            <div class="coin-admin-card {{ $billingEnabled ? 'coin-admin-card--accent' : 'coin-admin-card--danger' }}">
                <div class="coin-admin-kicker">Coin System</div>
                <div class="coin-admin-value">{{ $billingEnabled ? 'Enabled' : 'Disabled' }}</div>
                <p>Disabling stops billing, top-ups and transfers while keeping all data.</p>
                <label class="coin-admin-inline" style="margin-top:.75rem;font-size:.85rem;"><input type="checkbox" wire:model="billingEnabled"> Enable Coin System</label>
            </div>
            <div class="coin-admin-card">
                <div class="coin-admin-kicker">Billing state</div>
                <div class="coin-admin-value">{{ $paused || $maintenance ? 'Paused' : 'Running' }}</div>
                <p>Paused or maintenance mode advances cursors without charging.</p>
                <div class="coin-admin-inline" style="margin-top:.75rem;font-size:.85rem;">
                    <label><input type="checkbox" wire:model="maintenance"> Maintenance mode</label>
                    <label><input type="checkbox" wire:model="paused"> Pause billing</label>
                    <label><input type="checkbox" wire:model="autoUnlockEnabled"> Auto-unlock after credit</label>
                </div>
            </div>
            <div class="coin-admin-card">
                <div class="coin-admin-kicker">User transfers</div>
                <div class="coin-admin-value">{{ $transfersEnabled ? 'Allowed' : 'Blocked' }}</div>
                <p>Per-wallet blocks still apply. Disabling here blocks every transfer.</p>
                <label class="coin-admin-inline" style="margin-top:.75rem;font-size:.85rem;"><input type="checkbox" wire:model="transfersEnabled"> Enable transfers</label>
            </div>
            <div class="coin-admin-card">
                <div class="coin-admin-kicker">Signup credit</div>
                <div class="coin-admin-value">{{ $signupEnabled ? 'Enabled' : 'Disabled' }}</div>
                <p>Only users created after activation receive the configured amount.</p>
                <label class="coin-admin-inline" style="margin-top:.75rem;font-size:.85rem;"><input type="checkbox" wire:model="signupEnabled"> Enable signup credit</label>
            </div>
        </div>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">User transfers</x-slot>
        <x-slot name="description">Controls user-to-user coin transfers. The minimum applies to each individual transfer and is checked on the server before any coins are debited.</x-slot>
        <div class="coin-admin-grid">
            <label class="coin-admin-field">
                <span>Enable transfers</span>
                <span class="coin-admin-inline"><input type="checkbox" wire:model="transfersEnabled"> Allow users to transfer coins</span>
                <small>Per-wallet blocks and frozen wallets still apply.</small>
            </label>
            <label class="coin-admin-field">
                <span>Minimum Coin Transfer Amount</span>
                <input class="coin-admin-input" type="text" inputmode="decimal" wire:model="minimumTransfer" placeholder="0">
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
            <label class="coin-admin-field"><span>Currency name</span><input class="coin-admin-input" type="text" wire:model="currencyName"><small>Shown in wallet and cost labels.</small></label>
            <label class="coin-admin-field"><span>Symbol</span><input class="coin-admin-input" type="text" wire:model="currencySymbol"><small>Short suffix after amounts.</small></label>
            <label class="coin-admin-field"><span>Decimal places</span><input class="coin-admin-input" type="number" min="0" max="6" wire:model="currencyDecimals"><small>0-6; billing always keeps full internal precision.</small></label>
            <label class="coin-admin-field"><span>Signup credit (coins)</span><input class="coin-admin-input" type="text" wire:model="signupAmount"><small>Credited once to new users when enabled.</small></label>
        </div>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Billing &amp; safety thresholds</x-slot>
        <x-slot name="description">These values control warnings, payment suspension, grace, auto-delete and catch-up. All durations are entered in minutes.</x-slot>
        <div class="coin-admin-grid">
            <label class="coin-admin-field"><span>Grace period (minutes)</span><input class="coin-admin-input" type="number" min="0" wire:model="graceMinutes"><small>0 disables grace. During grace the server is not suspended immediately.</small></label>
            <label class="coin-admin-field"><span>Auto-delete (minutes)</span><input class="coin-admin-input" type="number" min="0" wire:model="autoDeleteMinutes"><small>0 disables deletion. Applies only to payment-suspended servers.</small></label>
            <label class="coin-admin-field"><span>Low-balance warning (minutes)</span><input class="coin-admin-input" type="number" min="1" wire:model="warningMinutes"><small>Send a warning when the current actual-usage runway is below this many minutes.</small></label>
            <label class="coin-admin-field"><span>Pre-suspension warning (minutes)</span><input class="coin-admin-input" type="number" min="1" wire:model="preSuspendMinutes"><small>Second, more urgent warning before suspension.</small></label>
            <label class="coin-admin-field"><span>Unlock minimum (coins)</span><input class="coin-admin-input" type="text" wire:model="unlockMin"><small>Manual unlock requires at least this available balance.</small></label>
            <label class="coin-admin-field"><span>Catch-up limit (minutes)</span><input class="coin-admin-input" type="number" min="1" wire:model="catchUpMinutes"><small>Older minutes become a visible gap instead of an unlimited catch-up.</small></label>
            <label class="coin-admin-field"><span>Auto-unlock minimum runway (minutes)</span><input class="coin-admin-input" type="number" min="0" wire:model="autoUnlockMinutes"><small>Estimated cost for this many minutes must be covered before an automatic payment unlock.</small></label>
        </div>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Top-ups</x-slot>
        <x-slot name="description">Top-ups are always reviewed manually. No automatic payment confirmation is implied.</x-slot>
        <div class="coin-admin-grid">
            <label class="coin-admin-field">
                <span>Currency symbol</span>
                <input class="coin-admin-input" type="text" wire:model="topupCurrencySymbol" maxlength="16">
                <small>Symbol used to display top-up amounts and payment limits. Examples: €, $, £, CHF.</small>
                @error('topupCurrencySymbol')
                    <small style="display:block;color:rgb(239,68,68);margin-top:.3rem;">{{ $message }}</small>
                @enderror
            </label>
            <label class="coin-admin-field">
                <span>Minimum top-up amount</span>
                <input class="coin-admin-input" type="text" wire:model="topupMinEur">
                <small>Minimum amount in {{ $topupCurrencySymbol !== '' ? $topupCurrencySymbol : '€' }}.</small>
            </label>
            <label class="coin-admin-field">
                <span>Maximum top-up amount</span>
                <input class="coin-admin-input" type="text" wire:model="topupMaxEur">
                <small>Maximum amount in {{ $topupCurrencySymbol !== '' ? $topupCurrencySymbol : '€' }}.</small>
            </label>
            <label class="coin-admin-field">
                <span>Coins per currency unit</span>
                <input class="coin-admin-input" type="text" wire:model="rateCoinsPerEur">
                <small>Coins credited per 1 unit of the configured payment currency. The numeric conversion is unchanged.</small>
            </label>
            <label class="coin-admin-field"><span>Discord link&#32;(optional)</span><input class="coin-admin-input" type="text" wire:model="discordUrl" placeholder="https://discord.gg/example"><small>Shown as a support link below the payment information.</small></label>
        </div>

        <div class="coin-admin-divider"></div>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:1rem;">
            <label class="coin-admin-field">
                <span>Payment information text</span>
                <textarea class="coin-admin-input" rows="9" wire:model.live.debounce.500ms="topupInstructions" placeholder="How to pay:&#10;1. Purchase a Paysafecard.&#10;2. Send the code to payment@example.com.&#10;3. Include your top-up request number."></textarea>
                <small>Line breaks are preserved. Safe http(s), www and e-mail addresses become clickable. Leave empty to show the standard fallback text.</small>
            </label>
            <div>
                <div class="coin-admin-kicker" style="margin-bottom:.4rem;">Live preview</div>
                <div class="coin-admin-preview">{!! $instructionsHtml !!}</div>
            </div>
        </div>

        <div class="coin-admin-divider"></div>

        <div class="coin-admin-grid">
            <div class="coin-admin-card">
                <h3>Paysafecard</h3>
                <p>Users can submit Paysafecard top-up requests. Administrators manually verify each PIN before crediting coins.</p>
                <div style="margin-top:.55rem;"><span class="coin-admin-badge coin-admin-badge--ok">Enabled</span></div>
            </div>
            <div class="coin-admin-card">
                <h3>Steam Gift Card</h3>
                <p>Users can submit Steam Gift Card codes. Administrators manually verify each code before crediting coins.</p>
                <div style="margin-top:.55rem;"><span class="coin-admin-badge coin-admin-badge--ok">Enabled</span></div>
            </div>
        </div>
    </x-filament::section>

    <div class="coin-admin-actions">
        <button type="button" wire:click="save" wire:loading.attr="disabled" wire:loading.class="coin-btn-loading" style="padding:.65rem 1.15rem;border-radius:.55rem;background:rgba(34,197,94,.18);font-weight:700;">Save settings</button>
        <span class="coin-admin-muted" style="align-self:center;">Changes are written to the plugin settings table and audited.</span>
    </div>
</x-filament-panels::page>
