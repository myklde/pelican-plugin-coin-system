<x-filament-panels::page>
    @include('coin-system::partials.admin-ui')

    <div class="coin-admin-grid">
        <div class="coin-admin-card {{ $billingPaused ? 'coin-admin-card--warn' : 'coin-admin-card--accent' }}">
            <div class="coin-admin-kicker">Billing state</div>
            <div class="coin-admin-value">{{ $billingPaused ? 'Paused' : 'Running' }}</div>
            <p>Last run: {{ $lastRun?->finished_at?->toDayDateTimeString() ?? 'never' }}</p>
            <div style="margin-top:.55rem;"><span class="coin-admin-badge {{ $lastRun?->status === 'ok' ? 'coin-admin-badge--ok' : 'coin-admin-badge--warn' }}">{{ $lastRun?->status ?? 'no run' }}</span></div>
        </div>
        <div class="coin-admin-card">
            <div class="coin-admin-kicker">Wallets</div>
            <div class="coin-admin-value">{{ $wallets }}</div>
            <p>{{ $frozen }} frozen · {{ $format($supply) }} in circulation</p>
        </div>
        <div class="coin-admin-card">
            <div class="coin-admin-kicker">Billing revenue</div>
            <div class="coin-admin-value">{{ $format($billing) }}</div>
            <p>All recorded server usage debits.</p>
        </div>
        <div class="coin-admin-card {{ $pendingTopups > 0 ? 'coin-admin-card--warn' : '' }}">
            <div class="coin-admin-kicker">Top-ups to review</div>
            <div class="coin-admin-value">{{ $pendingTopups }}</div>
            <p>{{ $formatPayment($topupTotal) }} approved in total.</p>
            @if($otherTopupTotals->isNotEmpty())
                <p style="font-size:.72rem;opacity:.7;margin-top:.25rem;">Other recorded currencies: {{ $otherTopupTotals->map(fn (array $row): string => $formatPayment($row['total'], $row['symbol']))->implode(' · ') }}</p>
            @endif
        </div>
        <div class="coin-admin-card">
            <div class="coin-admin-kicker">Open claims</div>
            <div class="coin-admin-value">{{ $format($claims) }}</div>
            <p>Unpaid usage retained as claims; never negative balances.</p>
        </div>
        <div class="coin-admin-card {{ $openGaps > 0 ? 'coin-admin-card--warn' : '' }}">
            <div class="coin-admin-kicker">Open gaps</div>
            <div class="coin-admin-value">{{ $openGaps }}</div>
            <p>Minutes without valid measurement are not charged.</p>
        </div>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:1rem;margin-top:1rem;">
        <x-filament::section>
            <x-slot name="heading">Most expensive servers</x-slot>
            @forelse($topServers as $row)
                <div style="display:flex;justify-content:space-between;gap:1rem;padding:.45rem 0;border-bottom:1px solid rgba(128,128,128,.12);">
                    <div style="min-width:0;">
                        <div style="font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">{{ $row->server_name ?? ('Server #' . $row->server_id) }}</div>
                        <div class="coin-admin-muted">#{{ $row->server_id }} · {{ $row->server_uuid }}</div>
                    </div>
                    <strong style="white-space:nowrap;">{{ $format((int) $row->total) }}</strong>
                </div>
            @empty
                <p class="coin-admin-muted">No billing data yet.</p>
            @endforelse
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">Top users by consumption</x-slot>
            @forelse($topUsers as $row)
                <div style="display:flex;justify-content:space-between;gap:1rem;padding:.45rem 0;border-bottom:1px solid rgba(128,128,128,.12);">
                    <span>{{ $row->username ?? ('User #' . $row->owner_id) }}</span>
                    <strong style="white-space:nowrap;">{{ $format((int) $row->total) }}</strong>
                </div>
            @empty
                <p class="coin-admin-muted">No billing data yet.</p>
            @endforelse
        </x-filament::section>
    </div>

    <x-filament::section>
        <x-slot name="heading">Operational health</x-slot>
        <div class="coin-admin-grid">
            <div class="coin-admin-card"><div class="coin-admin-kicker">Last usage sample</div><div class="coin-admin-value" style="font-size:1rem;">{{ $lastSample ?? 'never' }}</div><p>Fresh samples are required before billing can charge.</p></div>
            <div class="coin-admin-card"><div class="coin-admin-kicker">Failed jobs</div><div class="coin-admin-value">{{ $failedJobs }}</div><p>Investigate failed jobs before trusting the next billing cycle.</p></div>
            <div class="coin-admin-card"><div class="coin-admin-kicker">Manual credits</div><div class="coin-admin-value" style="font-size:1.2rem;">{{ $format($manual) }}</div><p>Administrative credits posted to wallets.</p></div>
            <div class="coin-admin-card"><div class="coin-admin-kicker">Transfer volume</div><div class="coin-admin-value" style="font-size:1.2rem;">{{ $format($transfers) }}</div><p>Total outgoing peer-to-peer transfers.</p></div>
        </div>
    </x-filament::section>
</x-filament-panels::page>
