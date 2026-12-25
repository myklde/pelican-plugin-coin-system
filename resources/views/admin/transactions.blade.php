<x-filament-panels::page>
    @include('coin-system::partials.admin-ui')

    <x-filament::section>
        <x-slot name="heading">Filter ledger</x-slot>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:1rem;">
            <label><span style="display:block;font-size:.8rem;">User ID</span><input type="number" wire:model.live="userId" style="width:100%;padding:.4rem;border-radius:.4rem;border:1px solid rgba(128,128,128,.35);background:transparent;color:inherit;"></label>
            <label><span style="display:block;font-size:.8rem;">Server ID</span><input type="number" wire:model.live="serverId" style="width:100%;padding:.4rem;border-radius:.4rem;border:1px solid rgba(128,128,128,.35);background:transparent;color:inherit;"></label>
            <label>
                <span style="display:block;font-size:.8rem;">Type</span>
                <select wire:model.live="type" style="width:100%;padding:.4rem;border-radius:.4rem;border:1px solid rgba(128,128,128,.35);background:transparent;color:inherit;">
                    <option value="">All</option>
                    @foreach($typeLabels as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label><span style="display:block;font-size:.8rem;">From</span><input type="date" wire:model.live="from" style="width:100%;padding:.4rem;border-radius:.4rem;border:1px solid rgba(128,128,128,.35);background:transparent;color:inherit;"></label>
            <label><span style="display:block;font-size:.8rem;">To</span><input type="date" wire:model.live="to" style="width:100%;padding:.4rem;border-radius:.4rem;border:1px solid rgba(128,128,128,.35);background:transparent;color:inherit;"></label>
        </div>
        <label style="display:flex;align-items:center;gap:.5rem;margin-top:1rem;font-size:.82rem;">
            <input type="checkbox" wire:model.live="rawLedger">
            Show raw minute ledger entries (audit view)
        </label>
        <p style="margin-top:.5rem;font-size:.78rem;opacity:.65;">
            Grouped view: server billing is shown once per server and UTC billing day. Raw view shows every source ledger entry.
        </p>
    </x-filament::section>

    @if($rawLedger)
        <x-filament::section>
            <x-slot name="heading">Raw ledger entries</x-slot>
            <div style="overflow-x:auto;"><table style="width:100%;border-collapse:collapse;font-size:.82rem;">
                <thead><tr style="text-align:left;border-bottom:1px solid rgba(128,128,128,.25);"><th style="padding:.4rem;">ID</th><th style="padding:.4rem;">User</th><th style="padding:.4rem;">Type</th><th style="padding:.4rem;">Amount</th><th style="padding:.4rem;">Balance</th><th style="padding:.4rem;">Server</th><th style="padding:.4rem;">Time</th></tr></thead>
                <tbody>
                @foreach($rawEntries as $entry)
                    <tr style="border-bottom:1px solid rgba(128,128,128,.1);">
                        <td style="padding:.4rem;">{{ $entry->id }}</td>
                        <td style="padding:.4rem;">{{ $entry->user_id }}</td>
                        <td style="padding:.4rem;">{{ $entry->transaction?->type }}</td>
                        <td style="padding:.4rem;">{{ $format((int) $entry->amount_micros) }}</td>
                        <td style="padding:.4rem;">{{ $format((int) $entry->balance_after_micros) }}</td>
                        <td style="padding:.4rem;">{{ $entry->server_id ?? '-' }}</td>
                        <td style="padding:.4rem;">{{ $entry->created_at?->toDateTimeString() }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
            <div style="margin-top:1rem;">{{ $rawEntries->links('coin-system::pagination') }}</div>
        </x-filament::section>
    @else
        <x-filament::section>
            <x-slot name="heading">Grouped transaction feed</x-slot>
            <div style="overflow-x:auto;"><table style="width:100%;border-collapse:collapse;font-size:.84rem;">
                <thead><tr style="text-align:left;border-bottom:1px solid rgba(128,128,128,.25);"><th style="padding:.4rem;">Time</th><th style="padding:.4rem;">User</th><th style="padding:.4rem;">Type</th><th style="padding:.4rem;">Details</th><th style="padding:.4rem;">Amount</th><th style="padding:.4rem;">Balance</th></tr></thead>
                <tbody>
                @forelse($entries as $entry)
                    <tr style="border-bottom:1px solid rgba(128,128,128,.1);">
                        <td style="padding:.4rem;white-space:nowrap;">{{ $entry['sort_at']?->toDateTimeString() }}</td>
                        <td style="padding:.4rem;">{{ $entry['username'] ?? '-' }}</td>
                        <td style="padding:.4rem;white-space:nowrap;">
                            @if($entry['is_billing'])
                                <span style="padding:.2rem .5rem;border-radius:999px;background:rgba(59,130,246,.12);font-size:.75rem;font-weight:600;">💻 Server usage</span>
                            @else
                                <span style="padding:.2rem .5rem;border-radius:999px;background:rgba(128,128,128,.12);font-size:.75rem;">{{ $typeLabels[$entry['tx_type']] ?? $entry['tx_type'] }}</span>
                            @endif
                        </td>
                        <td style="padding:.4rem;">
                            @if($entry['is_billing'])
                                <div style="font-weight:600;">{{ $entry['server_name'] }}</div>
                                <div style="font-size:.75rem;opacity:.65;">{{ $entry['minute_count'] }} measured minute(s) · {{ $entry['day'] }} UTC</div>
                            @else
                                <div>{{ $entry['meta']['reason'] ?? $entry['meta']['request_id'] ?? '-' }}</div>
                                @if($entry['server_name'])<div style="font-size:.75rem;opacity:.65;">{{ $entry['server_name'] }}</div>@endif
                            @endif
                        </td>
                        <td style="padding:.4rem;white-space:nowrap;font-weight:600;color:{{ (int) $entry['amount_micros'] < 0 ? 'rgb(239,68,68)' : 'rgb(34,197,94)' }};">{{ $format((int) $entry['amount_micros']) }}</td>
                        <td style="padding:.4rem;white-space:nowrap;">{{ $entry['balance_after_micros'] !== null ? $format((int) $entry['balance_after_micros']) : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" style="padding:1rem;opacity:.7;">No transactions.</td></tr>
                @endforelse
                </tbody>
            </table></div>
            <div style="margin-top:1rem;">{{ $entries->links('coin-system::pagination') }}</div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
