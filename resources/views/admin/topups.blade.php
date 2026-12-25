<x-filament-panels::page>
    @include('coin-system::partials.admin-ui')

    <div class="coin-admin-grid">
        <div class="coin-admin-card {{ $pendingCount > 0 ? 'coin-admin-card--warn' : 'coin-admin-card--accent' }}">
            <div class="coin-admin-kicker">Pending review</div>
            <div class="coin-admin-value">{{ $pendingCount }}</div>
            <p>Requests waiting for manual verification.</p>
        </div>
        <div class="coin-admin-card">
            <div class="coin-admin-kicker">Approved</div>
            <div class="coin-admin-value">{{ (int) ($counts['approved'] ?? 0) }}</div>
            <p>Coins were credited after review.</p>
        </div>
        <div class="coin-admin-card">
            <div class="coin-admin-kicker">Rejected</div>
            <div class="coin-admin-value">{{ (int) ($counts['rejected'] ?? 0) }}</div>
            <p>Requests rejected with a reason.</p>
        </div>
        <div class="coin-admin-card">
            <div class="coin-admin-kicker">Cancelled / reversed</div>
            <div class="coin-admin-value">{{ (int) ($counts['cancelled'] ?? 0) + (int) ($counts['reversed'] ?? 0) }}</div>
            <p>Cancelled requests and reversed credits.</p>
        </div>
    </div>

    <x-filament::section>
        <x-slot name="heading">Top-up requests</x-slot>
        <x-slot name="description">Approval credits the wallet. Rejection and reversal require a reason. This is always a manual process.</x-slot>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:1rem;margin-bottom:1rem;">
            <label class="coin-admin-field">
                <span>Status</span>
                <select wire:model.live="status" class="coin-admin-input">
                    <option value="">All</option>
                    <option value="pending">Pending</option>
                    <option value="approved">Approved</option>
                    <option value="rejected">Rejected</option>
                    <option value="cancelled">Cancelled</option>
                    <option value="reversed">Reversed</option>
                </select>
            </label>
            <label class="coin-admin-field">
                <span>Reason / note</span>
                <input type="text" wire:model="note" class="coin-admin-input" placeholder="Required for rejection or reversal">
                <small>Stored on the request and shown to the user.</small>
            </label>
        </div>

        <div class="coin-admin-table-wrap">
            <table class="coin-admin-table">
                <thead><tr><th>ID</th><th>User</th><th>Amount</th><th>Method</th><th>Reference / note</th><th>Status</th><th>Discord</th><th>Created</th><th>Actions</th></tr></thead>
                <tbody>
                @forelse($requests as $request)
                    <tr style="{{ $request->status === 'pending' ? 'background:rgba(245,158,11,.05);' : '' }}">
                        <td>#{{ $request->id }}</td>
                        <td>{{ $request->user?->username ?? $request->user_id }}</td>
                        <td>
                            <div style="font-weight:600;">{{ $formatRequestAmount($request) }}</div>
                            <div class="coin-admin-muted">{{ $format((int) $request->coins_micros) }}</div>
                        </td>
                        <td>{{ $methodLabel((string) $request->method) }}</td>
                        <td>
                            <div>{{ $request->reference ?: '—' }}</div>
                            @if($request->note)<div class="coin-admin-muted">{{ $request->note }}</div>@endif
                        </td>
                        <td>
                            <span class="coin-admin-badge {{ $request->status === 'pending' ? 'coin-admin-badge--warn' : ($request->status === 'approved' ? 'coin-admin-badge--ok' : ($request->status === 'rejected' ? 'coin-admin-badge--danger' : 'coin-admin-badge--info')) }}">{{ ucfirst($request->status) }}</span>
                        </td>
                        <td>
                            @if($request->discord_message_status)
                                <span class="coin-admin-badge {{ in_array($request->discord_message_status, ['approved', 'rejected', 'cancelled', 'reversed'], true) ? 'coin-admin-badge--info' : 'coin-admin-badge--ok' }}">{{ ucfirst($request->discord_message_status) }}</span>
                                @if($request->discord_message_error)
                                    <div class="coin-admin-muted" title="{{ $request->discord_message_error }}" style="max-width:180px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">{{ $request->discord_message_error }}</div>
                                @endif
                            @elseif($request->discord_message_error)
                                <span class="coin-admin-badge coin-admin-badge--danger" title="{{ $request->discord_message_error }}">Failed</span>
                                <div class="coin-admin-muted" style="max-width:180px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">{{ $request->discord_message_error }}</div>
                            @elseif($request->discord_notified_at)
                                <span class="coin-admin-badge coin-admin-badge--ok">Sent</span>
                            @elseif($request->discord_notification_error)
                                <span class="coin-admin-badge coin-admin-badge--danger" title="{{ $request->discord_notification_error }}">Failed</span>
                                <div class="coin-admin-muted" style="max-width:180px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">{{ $request->discord_notification_error }}</div>
                            @else
                                <span class="coin-admin-badge coin-admin-badge--info">Not sent</span>
                            @endif
                            @if($request->discord_message_id && ($request->discord_message_status !== $request->status || $request->discord_message_error))
                                <div style="margin-top:.3rem;"><button type="button" wire:click="retryDiscord({{ $request->id }})" wire:loading.attr="disabled" wire:loading.class="coin-btn-loading" style="padding:.2rem .45rem;border-radius:.3rem;background:rgba(59,130,246,.12);font-size:.68rem;">Retry Discord</button></div>
                            @endif
                        </td>
                        <td>{{ $request->created_at?->toDateTimeString() }}</td>
                        <td>
                            <div style="display:flex;gap:.35rem;flex-wrap:wrap;">
                                @if($request->status === 'pending')
                                    <button type="button" wire:click="approve({{ $request->id }})" wire:loading.attr="disabled" wire:loading.class="coin-btn-loading" style="padding:.3rem .55rem;border-radius:.35rem;background:rgba(34,197,94,.15);">Approve</button>
                                    <button type="button" wire:click="reject({{ $request->id }})" wire:loading.attr="disabled" wire:loading.class="coin-btn-loading" style="padding:.3rem .55rem;border-radius:.35rem;background:rgba(239,68,68,.15);">Reject</button>
                                @elseif($request->status === 'approved')
                                    <button type="button" wire:click="reverse({{ $request->id }})" wire:loading.attr="disabled" wire:loading.class="coin-btn-loading" style="padding:.3rem .55rem;border-radius:.35rem;background:rgba(245,158,11,.15);">Reverse</button>
                                @endif
                                @if($request->paysafecard_code_hash && ! $request->paysafecard_code_deleted_at)
                                    <button type="button" wire:click="showCode({{ $request->id }})" wire:loading.attr="disabled" wire:loading.class="coin-btn-loading" style="padding:.3rem .55rem;border-radius:.35rem;background:rgba(59,130,246,.15);">👁 Show Paysafecard PIN</button>
                                @endif
                                @if($request->steam_code_hash && ! $request->steam_code_deleted_at)
                                    <button type="button" wire:click="showSteamCode({{ $request->id }})" wire:loading.attr="disabled" wire:loading.class="coin-btn-loading" style="padding:.3rem .55rem;border-radius:.35rem;background:rgba(59,130,246,.15);">👁 Show Steam code</button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="coin-admin-muted" style="padding:1rem;">No top-up requests match this filter.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>

    @if($revealedRequestId)
        @php
            $isSteam = $revealedType === 'steam';
            $codeLabel = $isSteam ? 'Steam Gift Card code' : 'Paysafecard PIN';
        @endphp
        <x-filament::section>
            <x-slot name="heading">🔐 {{ $codeLabel }} for request #{{ $revealedRequestId }}</x-slot>
            <x-slot name="description">Sensitive payment information. It is shown only to authorized administrators and is never placed in the URL.</x-slot>
            <div class="coin-admin-card coin-admin-card--warn" style="display:flex;flex-wrap:wrap;align-items:center;gap:.75rem;">
                <code style="font-size:1.15rem;font-weight:700;letter-spacing:.08em;overflow-wrap:anywhere;">{{ $revealedCode }}</code>
                <button type="button" onclick="navigator.clipboard.writeText(@js($revealedCode))" class="coin-admin-input" style="width:auto;padding:.4rem .7rem;">Copy {{ $isSteam ? 'code' : 'PIN' }}</button>
                <button type="button" wire:click="hideCode" class="coin-admin-input" style="width:auto;padding:.4rem .7rem;background:rgba(107,114,128,.15);">Hide {{ $isSteam ? 'code' : 'PIN' }}</button>
            </div>
            <p class="coin-admin-muted" style="margin-top:.7rem;">Viewing this {{ $isSteam ? 'code' : 'PIN' }} was recorded in the audit log without the value.</p>
        </x-filament::section>
    @endif
</x-filament-panels::page>
