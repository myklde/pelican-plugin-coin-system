<x-filament-panels::page>
    @include('coin-system::partials.action-ui')

    @if($topupInformation !== '')
        <x-filament::section>
            <x-slot name="heading">Top-up Information</x-slot>
            <div style="font-size:.9rem;line-height:1.6;white-space:pre-wrap;overflow-wrap:anywhere;">{{ $topupInformation }}</div>
        </x-filament::section>
    @endif

    <x-filament::section>
        <x-slot name="heading">Top up coins</x-slot>
        <x-slot name="description">
            Request the number of coins you need. An administrator reviews every request manually and credits coins only after confirming the arrangement with you.
        </x-slot>

        <p style="font-size:.85rem;opacity:.75;margin-bottom:1rem;">
            Do not include payment credentials in the message.
        </p>

        <form wire:submit="submit" style="display:grid;gap:1rem;max-width:560px;">
            <label>
                <span style="display:block;font-size:.8rem;margin-bottom:.3rem;">Requested coin amount</span>
                <input type="text" wire:model="coins" inputmode="decimal" autocomplete="off" required placeholder="e.g. 1000" style="width:100%;padding:.5rem;border-radius:.4rem;border:1px solid rgba(128,128,128,.35);background:transparent;color:inherit;">
            </label>
            <label>
                <span style="display:block;font-size:.8rem;margin-bottom:.3rem;">Message to the administrator (optional)</span>
                <textarea wire:model="message" rows="4" maxlength="2000" placeholder="e.g. I would like to add coins to my account. My proposal would be ..." style="width:100%;padding:.5rem;border-radius:.4rem;border:1px solid rgba(128,128,128,.35);background:transparent;color:inherit;"></textarea>
            </label>
            <button type="submit" wire:loading.attr="disabled" wire:loading.class="coin-btn-loading" style="padding:.6rem 1rem;border-radius:.5rem;background:rgba(59,130,246,.2);font-weight:600;">Submit request</button>
        </form>
    </x-filament::section>

    @if($supportUrl)
        <x-filament::section>
            <x-slot name="heading">Support</x-slot>
            <p style="font-size:.85rem;">
                Questions about a request? <a href="{{ $supportUrl }}" target="_blank" rel="noopener noreferrer" style="text-decoration:underline;">Contact support</a>
            </p>
        </x-filament::section>
    @endif

    <x-filament::section>
        <x-slot name="heading">Your requests</x-slot>
        <div style="overflow-x:auto;">
            <table style="width:100%;border-collapse:collapse;font-size:.85rem;">
                <thead>
                    <tr style="text-align:left;border-bottom:1px solid rgba(128,128,128,.25);">
                        <th style="padding:.4rem;">#</th>
                        <th style="padding:.4rem;">Requested coins</th>
                        <th style="padding:.4rem;">Payment arrangement / method</th>
                        <th style="padding:.4rem;">Status</th>
                        <th style="padding:.4rem;">Created</th>
                        <th style="padding:.4rem;"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($requests as $request)
                        <tr style="border-bottom:1px solid rgba(128,128,128,.1);">
                            <td style="padding:.4rem;">{{ $request->id }}</td>
                            <td style="padding:.4rem;">{{ $formatRequestAmount($request) }}</td>
                            <td style="padding:.4rem;">
                                <div>{{ $methodLabel($request->method) }}</div>
                                @if($request->note)
                                    <div style="font-size:.75rem;opacity:.65;">{{ $request->note }}</div>
                                @endif
                            </td>
                            <td style="padding:.4rem;">
                                <span style="padding:.2rem .5rem;border-radius:999px;font-size:.72rem;background:{{ $request->status === 'pending' ? 'rgba(245,158,11,.14)' : 'rgba(128,128,128,.12)' }};">{{ ucfirst($request->status) }}</span>
                                @if($request->review_note)
                                    <div style="font-size:.72rem;opacity:.65;margin-top:.2rem;">{{ $request->review_note }}</div>
                                @endif
                            </td>
                            <td style="padding:.4rem;">{{ $request->created_at?->toDateString() }}</td>
                            <td style="padding:.4rem;">
                                @if($request->status === 'pending')
                                    <button type="button" wire:click="cancel({{ $request->id }})" wire:loading.attr="disabled" wire:loading.class="coin-btn-loading" style="padding:.3rem .6rem;border-radius:.35rem;background:rgba(239,68,68,.15);">Cancel</button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" style="padding:1rem;opacity:.7;">No requests.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
