<x-filament-panels::page>
    @include('coin-system::partials.admin-ui')

    <div class="coin-admin-grid">
        <div class="coin-admin-card {{ $gaps > 0 ? 'coin-admin-card--warn' : 'coin-admin-card--accent' }}"><div class="coin-admin-kicker">Last billing run</div><div class="coin-admin-value" style="font-size:1rem;">{{ $state->last_billing_run_at ?? 'never' }}</div><p>Last success: {{ $state->last_billing_ok_at ?? 'never' }}</p></div>
        <div class="coin-admin-card"><div class="coin-admin-kicker">Last usage sample</div><div class="coin-admin-value" style="font-size:1rem;">{{ $lastSample ?? 'never' }}</div><p>{{ $samplesFiveMinutes }} samples in the last 5 minutes.</p></div>
        <div class="coin-admin-card {{ $queue > 0 ? 'coin-admin-card--warn' : '' }}"><div class="coin-admin-kicker">Queue jobs</div><div class="coin-admin-value">{{ $queue }}</div><p>Pending jobs in the queue.</p></div>
        <div class="coin-admin-card {{ $failed > 0 ? 'coin-admin-card--danger' : '' }}"><div class="coin-admin-kicker">Failed jobs</div><div class="coin-admin-value">{{ $failed }}</div><p>Review failed jobs before the next cycle.</p></div>
        <div class="coin-admin-card {{ $gaps > 0 ? 'coin-admin-card--warn' : '' }}"><div class="coin-admin-kicker">Open gaps</div><div class="coin-admin-value">{{ $gaps }}</div><p>{{ $noUsageGaps }} are no-usage gaps; no charges were invented.</p></div>
        <div class="coin-admin-card"><div class="coin-admin-kicker">Coin DB</div><div class="coin-admin-value">{{ $dbSize }} MB</div><p>Last backup: {{ $lastBackup?->created_at?->toDateTimeString() ?? 'never' }}</p></div>
        <div class="coin-admin-card {{ $reconcile['ok'] ? '' : 'coin-admin-card--danger' }}"><div class="coin-admin-kicker">Reconciliation</div><div class="coin-admin-value" style="font-size:1.15rem;">{{ $reconcile['ok'] ? 'Clean' : count($reconcile['mismatches']) . ' mismatch' }}</div><p>Wallet balances against the append-only ledger.</p></div>
    </div>

    <div class="coin-admin-actions">
        @if($canOperate)<button type="button" wire:click="runReconcile" wire:loading.attr="disabled" wire:loading.class="coin-btn-loading" style="padding:.45rem .8rem;border-radius:.4rem;background:rgba(34,197,94,.15);">Reconcile</button>@endif
        @if($canOperate)<button type="button" wire:click="runBilling" wire:loading.attr="disabled" wire:loading.class="coin-btn-loading" style="padding:.45rem .8rem;border-radius:.4rem;background:rgba(59,130,246,.15);">Run billing now</button>@endif
        @if($canOperate)<button type="button" wire:click="runSample" wire:loading.attr="disabled" wire:loading.class="coin-btn-loading" style="padding:.45rem .8rem;border-radius:.4rem;background:rgba(168,85,247,.15);">Collect usage sample</button>@endif
        @if($canOperate)<button type="button" wire:click="runEnforce" wire:loading.attr="disabled" wire:loading.class="coin-btn-loading" style="padding:.45rem .8rem;border-radius:.4rem;background:rgba(245,158,11,.15);">Enforce</button>@endif
        @if($canManageBilling)<button type="button" wire:click="togglePause" wire:loading.attr="disabled" wire:loading.class="coin-btn-loading" style="padding:.45rem .8rem;border-radius:.4rem;background:rgba(239,68,68,.15);">{{ $paused ? 'Resume billing' : 'Pause billing' }}</button>@endif
    </div>

    <x-filament::section>
        <x-slot name="heading">Audit log (last 100)</x-slot>
        <div class="coin-admin-table-wrap">
            <table class="coin-admin-table">
                <thead><tr><th>Time</th><th>Actor</th><th>Action</th><th>Target</th><th>Reason</th></tr></thead>
                <tbody>
                    @forelse($audit as $entry)
                        <tr>
                            <td style="white-space:nowrap;">{{ $entry->created_at?->toDateTimeString() }}</td>
                            <td>{{ $entry->actor_id ?? 'system' }}</td>
                            <td>{{ $entry->action }}</td>
                            <td>{{ $entry->subject_type }}{{ $entry->subject_id ? '#'.$entry->subject_id : '' }}</td>
                            <td>{{ $entry->reason }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="coin-admin-muted">No audit entries yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
