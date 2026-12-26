<x-filament-panels::page>
    @include('coin-system::partials.admin-ui')

    <x-filament::section>
        <x-slot name="heading">Find a wallet</x-slot>
        <x-slot name="description">Search by username or e-mail. Opening a wallet shows balances, claims and all administrative actions.</x-slot>
        <input type="text" wire:model.live.debounce.400ms="search" class="coin-admin-input" placeholder="Username or e-mail" style="max-width:440px;">
        <div class="coin-admin-table-wrap" style="margin-top:1rem;">
            <table class="coin-admin-table">
                <thead><tr><th>User</th><th>Regular</th><th>Bonus</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @forelse($wallets as $wallet)
                    <tr>
                        <td>{{ $wallet->user?->username ?? ('#'.$wallet->user_id) }}</td>
                        <td>{{ $format((int) $wallet->regular_micros) }}</td>
                        <td>{{ $format((int) $wallet->bonus_micros) }}</td>
                        <td>
                            <span class="coin-admin-badge {{ $wallet->frozen_at ? 'coin-admin-badge--danger' : ($wallet->transfers_blocked_at ? 'coin-admin-badge--warn' : 'coin-admin-badge--ok') }}">
                                {{ $wallet->frozen_at ? 'Frozen' : ($wallet->transfers_blocked_at ? 'Transfers blocked' : 'Active') }}
                            </span>
                        </td>
                        <td>@if($canViewDetail)<button type="button" wire:click="select({{ $wallet->id }})" wire:loading.attr="disabled" wire:loading.class="coin-btn-loading" style="padding:.3rem .6rem;border-radius:.35rem;background:rgba(59,130,246,.15);">Open</button>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="coin-admin-muted" style="padding:1rem;">No wallets match this search.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>

    @if($selected)
        <div class="coin-admin-grid">
            <div class="coin-admin-card coin-admin-card--accent">
                <div class="coin-admin-kicker">Selected wallet</div>
                <div class="coin-admin-value">{{ $selected->user?->username ?? ('#' . $selected->user_id) }}</div>
                <p>User ID {{ $selected->user_id }} · wallet #{{ $selected->id }}</p>
            </div>
            <div class="coin-admin-card"><div class="coin-admin-kicker">Regular balance</div><div class="coin-admin-value">{{ $format((int) $selected->regular_micros) }}</div><p>Spendable regular coins.</p></div>
            <div class="coin-admin-card"><div class="coin-admin-kicker">Bonus balance</div><div class="coin-admin-value">{{ $format((int) $selected->bonus_micros) }}</div><p>Bonus is consumed before regular coins.</p></div>
            <div class="coin-admin-card {{ $selected->frozen_at ? 'coin-admin-card--danger' : '' }}">
                <div class="coin-admin-kicker">Wallet state</div>
                <div class="coin-admin-value" style="font-size:1.15rem;">{{ $selected->frozen_at ? 'Frozen' : ($selected->transfers_blocked_at ? 'Transfers blocked' : 'Active') }}</div>
                <p>{{ $selected->frozen_at ? 'Billing is paused for owned servers.' : 'Transfers and billing follow the active rules.' }}</p>
            </div>
        </div>

        <x-filament::section>
            <x-slot name="heading">Balance correction</x-slot>
            <x-slot name="description">Every adjustment needs a reason and creates an audited ledger entry.</x-slot>
            <div class="coin-admin-grid">
                <label class="coin-admin-field"><span>Amount (coins)</span><input class="coin-admin-input" type="text" wire:model="amount" placeholder="e.g. 5.00"></label>
                <label class="coin-admin-field"><span>Reason (required)</span><input class="coin-admin-input" type="text" wire:model="reason" placeholder="Explain the correction"></label>
            </div>
            <div class="coin-admin-actions">
                @if($canCredit)<button type="button" wire:click="credit" wire:loading.attr="disabled" wire:loading.class="coin-btn-loading" style="padding:.45rem .8rem;border-radius:.4rem;background:rgba(34,197,94,.15);">Credit</button>@endif
                @if($canDebit)<button type="button" wire:click="debit" wire:loading.attr="disabled" wire:loading.class="coin-btn-loading" style="padding:.45rem .8rem;border-radius:.4rem;background:rgba(239,68,68,.15);">Debit</button>@endif
            </div>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">Wallet controls</x-slot>
            <x-slot name="description">Freeze pauses billing for owned servers; transfer blocking only affects user-to-user transfers.</x-slot>
            <div class="coin-admin-actions">
                @if($canFreeze)<button type="button" wire:click="freeze" wire:loading.attr="disabled" wire:loading.class="coin-btn-loading" style="padding:.45rem .8rem;border-radius:.4rem;background:rgba(239,68,68,.15);">Freeze wallet</button>
                <button type="button" wire:click="unfreeze" wire:loading.attr="disabled" wire:loading.class="coin-btn-loading" style="padding:.45rem .8rem;border-radius:.4rem;background:rgba(34,197,94,.15);">Unfreeze wallet</button>@endif
                @if($canToggleTransfers)<button type="button" wire:click="toggleTransfers" wire:loading.attr="disabled" wire:loading.class="coin-btn-loading" style="padding:.45rem .8rem;border-radius:.4rem;background:rgba(245,158,11,.15);">Toggle transfers</button>@endif
                @if($canExclude)<button type="button" wire:click="excludeUser" wire:loading.attr="disabled" wire:loading.class="coin-btn-loading" style="padding:.45rem .8rem;border-radius:.4rem;background:rgba(107,114,128,.15);">Exclude from billing</button>@endif
            </div>
            <p class="coin-admin-muted">A reason is required for freeze, unfreeze, transfer changes and billing exclusion.</p>

            @if($selectedClaims->isNotEmpty())
                <div class="coin-admin-card coin-admin-card--warn" style="margin-top:1rem;">
                    <div class="coin-admin-kicker">Open claims</div>
                    <div class="coin-admin-value" style="font-size:1.2rem;">{{ $format((int) $selectedClaims->sum('remaining_micros')) }}</div>
                    @foreach($selectedClaims as $claim)
                        <div class="coin-admin-muted">{{ $claim->reason }} · {{ $format((int) $claim->remaining_micros) }}</div>
                    @endforeach
                </div>
            @endif
        </x-filament::section>

        @if($canGrantBonus)
        <x-filament::section>
            <x-slot name="heading">Grant bonus coins</x-slot>
            <x-slot name="description">Bonus lots can expire and are consumed before regular balance.</x-slot>
            <div class="coin-admin-grid">
                <label class="coin-admin-field"><span>Bonus amount (coins)</span><input class="coin-admin-input" type="text" wire:model="bonusAmount"></label>
                <label class="coin-admin-field"><span>Expiry (optional, UTC)</span><input class="coin-admin-input" type="datetime-local" wire:model="bonusExpires"></label>
                <div style="align-self:end;"><button type="button" wire:click="grantBonus" wire:loading.attr="disabled" wire:loading.class="coin-btn-loading" style="padding:.45rem .8rem;border-radius:.4rem;background:rgba(59,130,246,.15);">Grant bonus</button></div>
            </div>
        </x-filament::section>
        @endif
    @endif
</x-filament-panels::page>
