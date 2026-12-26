<x-filament-panels::page>
    @include('coin-system::partials.admin-ui')

    <x-filament::section>
        <x-slot name="heading">Tariffs</x-slot>
        <x-slot name="description">Prices apply to actual Wings usage and are entered in Coins ({{ $symbol }}). CPU is priced per 100% actual usage (one full core). RAM and SSD are priced per actual MiB. Up to {{ \CoinSystem\Support\CoinPrice::MAX_DECIMALS }} decimal places are supported.</x-slot>

        <div style="display:flex;flex-wrap:wrap;gap:.5rem;margin-bottom:1rem;">
            @foreach($tariffs as $tariff)
                <button type="button" wire:click="selectTariff({{ $tariff->id }})" wire:loading.attr="disabled" wire:loading.class="coin-btn-loading" style="padding:.4rem .7rem;border-radius:999px;background:{{ (string)$tariff->id === $tariffId ? 'rgba(59,130,246,.22)' : 'rgba(128,128,128,.12)' }};font-size:.82rem;">
                    {{ $tariff->name }}{{ $tariff->is_default ? ' (Default)' : '' }}
                </button>
            @endforeach
        </div>

        <div class="coin-admin-grid">
            <label class="coin-admin-field"><span>RAM price · Coins per MiB-minute</span><input class="coin-admin-input" type="text" inputmode="decimal" autocomplete="off" placeholder="0.0000000000" wire:model="memory"><small>You pay only for the memory your server actually uses.</small></label>
            <label class="coin-admin-field"><span>CPU price · Coins per 100% core-minute</span><input class="coin-admin-input" type="text" inputmode="decimal" autocomplete="off" placeholder="0.0000000000" wire:model="cpu"><small>You pay for actual CPU usage. 200% usage costs twice as much as 100%.</small></label>
            <label class="coin-admin-field"><span>SSD price · Coins per MiB-minute</span><input class="coin-admin-input" type="text" inputmode="decimal" autocomplete="off" placeholder="0.0000000000" wire:model="disk"><small>You pay only for the storage your server actually occupies.</small></label>
        </div>
        <div class="coin-admin-card coin-admin-card--accent" style="margin-top:1rem;">
            <h3>What a change does</h3>
            <p>Saving creates a new effective price version from the next closed minute. Already billed minutes keep their stored price snapshot. Assigned limits are never used as billing units.</p>
        </div>
        @if($canUpdate)<div class="coin-admin-actions"><button type="button" wire:click="savePrices" wire:loading.attr="disabled" wire:loading.class="coin-btn-loading" style="padding:.45rem .8rem;border-radius:.4rem;background:rgba(34,197,94,.15);">Save prices (new version)</button></div>@endif
    </x-filament::section>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:1rem;">
        <x-filament::section>
            <x-slot name="heading">Create a tariff</x-slot>
            <x-slot name="description">Use a separate tariff for special server groups, then assign it below.</x-slot>
            <div style="display:flex;gap:.5rem;flex-wrap:wrap;">
                <input class="coin-admin-input" type="text" wire:model="newTariffName" placeholder="Tariff name" style="max-width:280px;">
                @if($canUpdate)<button type="button" wire:click="createTariff" wire:loading.attr="disabled" wire:loading.class="coin-btn-loading" style="padding:.45rem .8rem;border-radius:.4rem;background:rgba(59,130,246,.15);">Create</button>@endif
            </div>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">Assign a server tariff</x-slot>
            <x-slot name="description">Leave unassigned servers on the default tariff.</x-slot>
            <div class="coin-admin-grid">
                <label class="coin-admin-field"><span>Server ID</span><input class="coin-admin-input" type="number" wire:model="serverId"></label>
                <label class="coin-admin-field"><span>Tariff ID</span><input class="coin-admin-input" type="number" wire:model="assignTariffId"></label>
            </div>
            <div class="coin-admin-actions">
                @if($canUpdate)<button type="button" wire:click="assignTariff" wire:loading.attr="disabled" wire:loading.class="coin-btn-loading" style="padding:.45rem .8rem;border-radius:.4rem;background:rgba(34,197,94,.15);">Assign</button>@endif
                @if($canUpdate)<button type="button" wire:click="removeTariff" wire:loading.attr="disabled" wire:loading.class="coin-btn-loading" style="padding:.45rem .8rem;border-radius:.4rem;background:rgba(107,114,128,.15);">Reset to default</button>@endif
            </div>
        </x-filament::section>
    </div>

    <x-filament::section>
        <x-slot name="heading">Price history</x-slot>
        <x-slot name="description">Historical versions are immutable snapshots used for the minutes they were effective. Prices are shown in Coins.</x-slot>
        <div class="coin-admin-table-wrap">
            <table class="coin-admin-table">
                <thead><tr><th>Tariff</th><th>Effective from</th><th>RAM price ({{ $symbol }} / MiB-min)</th><th>CPU price ({{ $symbol }} / 100% core-min)</th><th>SSD price ({{ $symbol }} / MiB-min)</th></tr></thead>
                <tbody>
                @forelse($prices as $price)
                    <tr><td>{{ $price->tariff?->name }}</td><td>{{ $price->effective_from?->toDateTimeString() }}</td><td>{{ $formatPrice($pricePico($price, 'memory')) }}</td><td>{{ $formatPrice($pricePico($price, 'cpu')) }}</td><td>{{ $formatPrice($pricePico($price, 'disk')) }}</td></tr>
                @empty
                    <tr><td colspan="5" class="coin-admin-muted">No price versions yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
