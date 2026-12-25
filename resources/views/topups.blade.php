<x-filament-panels::page>
    @include('coin-system::partials.action-ui')
    <x-filament::section>
        <x-slot name="heading">🪙 Top up coins</x-slot>
        <x-slot name="description">
            Requests are reviewed manually. Coins are credited only after an administrator confirms the payment.
        </x-slot>

        <p style="font-size:.85rem;opacity:.75;margin-bottom:1rem;">
            Minimum {{ $formatPayment($config['min']) }} · Maximum {{ $formatPayment($config['max']) }}.
            Current rate: 1 {{ $paymentSymbol }} = {{ $format($config['rate'] * 100) }}.
        </p>

        <form wire:submit="submit" style="display:grid;gap:1rem;max-width:560px;">
            <label>
                <span style="display:block;font-size:.8rem;margin-bottom:.3rem;">Amount ({{ $paymentSymbol }})</span>
                <input type="text" wire:model.live.debounce.500ms="eur" inputmode="decimal" required style="width:100%;padding:.5rem;border-radius:.4rem;border:1px solid rgba(128,128,128,.35);background:transparent;color:inherit;">
            </label>
            <div style="font-size:.9rem;">You receive: <strong>{{ $format($quote['coins']) }}</strong></div>
            <label>
                <span style="display:block;font-size:.8rem;margin-bottom:.3rem;">Payment method</span>
                <select wire:model.live="method" style="width:100%;padding:.5rem;border-radius:.4rem;border:1px solid rgba(128,128,128,.35);background:transparent;color:inherit;">
                    <option value="paysafecard">Paysafecard</option>
                    <option value="steam">Steam Gift Card</option>
                </select>
            </label>
            @if($method === 'steam')
                <label>
                    <span style="display:block;font-size:.8rem;margin-bottom:.3rem;">🎮 Steam Gift Card code</span>
                    <input type="text" wire:model="steamCode" autocomplete="off" autocapitalize="characters" spellcheck="false" style="width:100%;padding:.5rem;border-radius:.4rem;border:1px solid rgba(128,128,128,.35);background:transparent;color:inherit;font-family:ui-monospace,monospace;letter-spacing:.04em;" placeholder="Enter your Steam Gift Card code">
                    <small style="display:block;font-size:.72rem;opacity:.65;margin-top:.35rem;line-height:1.45;">
                        Your Steam Gift Card code will be securely stored and reviewed by an administrator. Coins will only be credited after successful manual verification.
                    </small>
                </label>
            @else
                <label>
                    <span style="display:block;font-size:.8rem;margin-bottom:.3rem;">💳 Paysafecard PIN</span>
                    <input type="text" wire:model="paysafecardCode" autocomplete="off" autocapitalize="characters" spellcheck="false" style="width:100%;padding:.5rem;border-radius:.4rem;border:1px solid rgba(128,128,128,.35);background:transparent;color:inherit;font-family:ui-monospace,monospace;letter-spacing:.04em;" placeholder="Enter your Paysafecard PIN">
                    <small style="display:block;font-size:.72rem;opacity:.65;margin-top:.35rem;line-height:1.45;">
                        Your Paysafecard PIN will be securely stored and reviewed by an administrator. Coins will only be credited after successful manual verification.
                    </small>
                </label>
            @endif
            <button type="submit" wire:loading.attr="disabled" wire:loading.class="coin-btn-loading" style="padding:.6rem 1rem;border-radius:.5rem;background:rgba(59,130,246,.2);font-weight:600;">Submit top-up request</button>
        </form>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Payment information</x-slot>
        <div style="padding:1rem;border-radius:.75rem;border:1px solid rgba(128,128,128,.16);background:rgba(128,128,128,.04);font-size:.88rem;line-height:1.6;overflow-wrap:anywhere;">
            {!! $instructionsHtml !!}
        </div>
        @if($discordUrl)
            <p style="margin-top:.75rem;font-size:.85rem;">
                Support: <a href="{{ $discordUrl }}" target="_blank" rel="noopener noreferrer" style="text-decoration:underline;">Discord</a>
            </p>
        @endif
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Your requests</x-slot>
        <div style="overflow-x:auto;">
            <table style="width:100%;border-collapse:collapse;font-size:.85rem;">
                <thead>
                    <tr style="text-align:left;border-bottom:1px solid rgba(128,128,128,.25);">
                        <th style="padding:.4rem;">#</th>
                        <th style="padding:.4rem;">{{ $paymentSymbol }}</th>
                        <th style="padding:.4rem;">Coins</th>
                        <th style="padding:.4rem;">Method</th>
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
                            <td style="padding:.4rem;">{{ $format((int) $request->coins_micros) }}</td>
                            <td style="padding:.4rem;">{{ $methodLabel((string) $request->method) }}</td>
                            <td style="padding:.4rem;">
                                <span style="padding:.2rem .5rem;border-radius:999px;font-size:.72rem;background:{{ $request->status === 'pending' ? 'rgba(245,158,11,.14)' : 'rgba(128,128,128,.12)' }};">{{ $request->status }}</span>
                            </td>
                            <td style="padding:.4rem;">{{ $request->created_at?->toDateString() }}</td>
                            <td style="padding:.4rem;">
                                @if($request->status === 'pending')
                                    <button type="button" wire:click="cancel({{ $request->id }})" wire:loading.attr="disabled" wire:loading.class="coin-btn-loading" style="padding:.3rem .6rem;border-radius:.35rem;background:rgba(239,68,68,.15);">Cancel</button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" style="padding:1rem;opacity:.7;">No requests.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
