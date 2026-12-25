<x-filament-panels::page>
    @include('coin-system::partials.admin-ui')

    <x-filament::section>
        <x-slot name="heading">Reporting range</x-slot>
        <x-slot name="description">Figures are based on ledger transactions in the selected UTC date range.</x-slot>
        <div class="coin-admin-grid">
            <label class="coin-admin-field"><span>From</span><input class="coin-admin-input" type="date" wire:model.live="from"></label>
            <label class="coin-admin-field"><span>To</span><input class="coin-admin-input" type="date" wire:model.live="to"></label>
            <label class="coin-admin-field"><span>User ID</span><input class="coin-admin-input" type="number" wire:model.live="userId"></label>
            <label class="coin-admin-field"><span>Server ID</span><input class="coin-admin-input" type="number" wire:model.live="serverId"></label>
            <label class="coin-admin-field"><span>Type</span><select class="coin-admin-input" wire:model.live="type"><option value="">All</option><option value="billing">Server usage</option><option value="topup">Top-up</option><option value="topup_reversal">Top-up reversal</option><option value="admin_adjust">Admin adjustment</option><option value="transfer_out">Transfer out</option><option value="transfer_in">Transfer in</option><option value="bonus_grant">Bonus credit</option></select></label>
        </div>
    </x-filament::section>

    <div class="coin-admin-grid">
        <div class="coin-admin-card coin-admin-card--accent"><div class="coin-admin-kicker">Billing revenue</div><div class="coin-admin-value">{{ $format($billing) }}</div><p>Server usage debits in the range.</p></div>
        <div class="coin-admin-card"><div class="coin-admin-kicker">Manual credits</div><div class="coin-admin-value">{{ $format($manual) }}</div><p>Administrative credits.</p></div>
        <div class="coin-admin-card"><div class="coin-admin-kicker">Top-up coins</div><div class="coin-admin-value">{{ $format($topup) }}</div><p>Approved top-ups credited.</p></div>
        <div class="coin-admin-card"><div class="coin-admin-kicker">Transfer volume</div><div class="coin-admin-value">{{ $format($transfer) }}</div><p>Outgoing peer-to-peer transfers.</p></div>
        <div class="coin-admin-card"><div class="coin-admin-kicker">Wallets</div><div class="coin-admin-value">{{ $wallets }}</div><p>{{ $frozen }} frozen · {{ $format($supply) }} total supply.</p></div>
    </div>

    <x-filament::section>
        <x-slot name="heading">By booking type</x-slot>
        <div class="coin-admin-table-wrap">
            <table class="coin-admin-table"><thead><tr><th>Type</th><th>Count</th><th>Total</th></tr></thead><tbody>
                @forelse($byType as $row)
                    <tr><td>{{ $typeLabels[$row->type] ?? $row->type }}</td><td>{{ $row->count }}</td><td>{{ $format((int) $row->total) }}</td></tr>
                @empty
                    <tr><td colspan="3" class="coin-admin-muted">No bookings in this range.</td></tr>
                @endforelse
            </tbody></table>
        </div>
    </x-filament::section>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:1rem;">
        <x-filament::section><x-slot name="heading">Most expensive servers</x-slot>
            @forelse($topServers as $row)<div style="display:flex;justify-content:space-between;gap:1rem;padding:.35rem 0;border-bottom:1px solid rgba(128,128,128,.12);"><span>#{{ $row->server_id }}</span><strong>{{ $format((int) $row->total) }}</strong></div>@empty<p class="coin-admin-muted">No data.</p>@endforelse
        </x-filament::section>
        <x-filament::section><x-slot name="heading">Top users</x-slot>
            @forelse($topUsers as $row)<div style="display:flex;justify-content:space-between;gap:1rem;padding:.35rem 0;border-bottom:1px solid rgba(128,128,128,.12);"><span>User #{{ $row->owner_id }}</span><strong>{{ $format((int) $row->total) }}</strong></div>@empty<p class="coin-admin-muted">No data.</p>@endforelse
        </x-filament::section>
    </div>
</x-filament-panels::page>
