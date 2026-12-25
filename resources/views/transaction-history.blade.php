<x-filament-panels::page>
    <x-filament::section>
        <x-slot name="heading">Filter transactions</x-slot>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:1rem;">
            <label>
                <span style="display:block;font-size:.8rem;margin-bottom:.3rem;">Type</span>
                <select wire:model.live="type" style="width:100%;padding:.45rem;border-radius:.4rem;border:1px solid rgba(128,128,128,.35);background:transparent;color:inherit;">
                    <option value="">All transactions</option>
                    @foreach($typeLabels as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>
                <span style="display:block;font-size:.8rem;margin-bottom:.3rem;">From</span>
                <input type="date" wire:model.live="from" style="width:100%;padding:.45rem;border-radius:.4rem;border:1px solid rgba(128,128,128,.35);background:transparent;color:inherit;">
            </label>
            <label>
                <span style="display:block;font-size:.8rem;margin-bottom:.3rem;">To</span>
                <input type="date" wire:model.live="to" style="width:100%;padding:.45rem;border-radius:.4rem;border:1px solid rgba(128,128,128,.35);background:transparent;color:inherit;">
            </label>
        </div>
        <p style="margin-top:.85rem;font-size:.8rem;opacity:.7;">
            Server usage is grouped by server and UTC billing day. Every minute charge remains fully recorded in the ledger.
        </p>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Transactions</x-slot>
        <div style="overflow-x:auto;">
            <table style="width:100%;border-collapse:collapse;font-size:.85rem;">
                <thead>
                    <tr style="text-align:left;border-bottom:1px solid rgba(128,128,128,.25);">
                        <th style="padding:.45rem;">Time</th>
                        <th style="padding:.45rem;">Type</th>
                        <th style="padding:.45rem;">Details</th>
                        <th style="padding:.45rem;">Amount</th>
                        <th style="padding:.45rem;">Balance after</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($entries as $entry)
                        <tr style="border-bottom:1px solid rgba(128,128,128,.1);">
                            <td style="padding:.45rem;white-space:nowrap;">{{ $entry['sort_at']?->toDayDateTimeString() }}</td>
                            <td style="padding:.45rem;white-space:nowrap;">
                                @if($entry['is_billing'])
                                    <span style="display:inline-flex;align-items:center;gap:.3rem;padding:.2rem .5rem;border-radius:999px;background:rgba(59,130,246,.12);font-size:.75rem;font-weight:600;">💻 Server usage</span>
                                @else
                                    <span style="display:inline-flex;align-items:center;padding:.2rem .5rem;border-radius:999px;background:rgba(128,128,128,.12);font-size:.75rem;">{{ $typeLabels[$entry['tx_type']] ?? $entry['tx_type'] }}</span>
                                @endif
                            </td>
                            <td style="padding:.45rem;">
                                @if($entry['is_billing'])
                                    <div style="font-weight:600;">{{ $entry['server_name'] }}</div>
                                    <div style="font-size:.75rem;opacity:.65;">
                                        {{ $entry['minute_count'] }} measured minute{{ $entry['minute_count'] === 1 ? '' : 's' }} · {{ $entry['day'] }} UTC
                                    </div>
                                @else
                                    <div>{{ $entry['meta']['reason'] ?? $entry['meta']['request_id'] ?? $entry['server_name'] ?? '-' }}</div>
                                    @if($entry['server_name'])
                                        <div style="font-size:.75rem;opacity:.65;">{{ $entry['server_name'] }}</div>
                                    @endif
                                @endif
                            </td>
                            <td style="padding:.45rem;white-space:nowrap;font-weight:600;color:{{ (int) $entry['amount_micros'] < 0 ? 'rgb(239,68,68)' : 'rgb(34,197,94)' }};">
                                {{ $format((int) $entry['amount_micros']) }}
                            </td>
                            <td style="padding:.45rem;white-space:nowrap;">
                                {{ $entry['balance_after_micros'] !== null ? $format((int) $entry['balance_after_micros']) : '—' }}
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" style="padding:1rem;opacity:.7;">No transactions.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div style="margin-top:1rem;">{{ $entries->links('coin-system::pagination') }}</div>
    </x-filament::section>
</x-filament-panels::page>
