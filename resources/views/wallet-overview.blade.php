<x-filament-panels::page>
    @include('coin-system::partials.action-ui')
    @if($maintenance)
        <div style="margin-bottom:1rem;padding:.75rem 1rem;border-radius:.5rem;background:rgba(245,158,11,.12);">
            The Coin System is in maintenance mode. Billing, top-ups, and transfers are paused.
        </div>
    @endif

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:1rem;">
        <x-filament::section>
            <div style="font-size:.8rem;opacity:.7;">Total balance</div>
            <div style="font-size:2rem;font-weight:800;">{{ $format($balances['total']) }}</div>
            <div style="font-size:.8rem;opacity:.7;">{{ $currencyName }}</div>
        </x-filament::section>
        <x-filament::section>
            <div style="font-size:.8rem;opacity:.7;">Regular coins</div>
            <div style="font-size:1.5rem;font-weight:700;">{{ $format($balances['regular']) }}</div>
        </x-filament::section>
        <x-filament::section>
            <div style="font-size:.8rem;opacity:.7;">Bonus coins</div>
            <div style="font-size:1.5rem;font-weight:700;">{{ $format($balances['bonus']) }}</div>
        </x-filament::section>
    </div>

    @if($wallet->frozen_at)
        <div style="margin-top:1rem;padding:.75rem 1rem;border-radius:.5rem;background:rgba(239,68,68,.12);">
            Your wallet is frozen. Billing is stopped and transfers are blocked.
        </div>
    @elseif($wallet->transfers_blocked_at)
        <div style="margin-top:1rem;padding:.75rem 1rem;border-radius:.5rem;background:rgba(245,158,11,.12);">
            Transfers are disabled for your wallet.
        </div>
    @endif

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:1rem;margin-top:1rem;">
        <x-filament::section>
            <x-slot name="heading">Bonus coins</x-slot>
            @forelse($bonusLots as $lot)
                <div style="display:flex;justify-content:space-between;gap:1rem;padding:.4rem 0;border-bottom:1px solid rgba(128,128,128,.15);">
                    <div>
                        <div style="font-weight:600;">{{ $format((int) $lot->remaining_micros) }}</div>
                        <div style="font-size:.75rem;opacity:.7;">{{ $lot->reason ?: 'Bonus' }}</div>
                    </div>
                    <div style="font-size:.8rem;text-align:right;">
                        @if($lot->expires_at)
                            Expires: {{ $lot->expires_at->toDateString() }}
                        @else
                            No expiry
                        @endif
                    </div>
                </div>
            @empty
                <p style="opacity:.7;">No active bonus coins.</p>
            @endforelse
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">Open claims</x-slot>
            @forelse($claims as $claim)
                <div style="display:flex;justify-content:space-between;gap:1rem;padding:.4rem 0;border-bottom:1px solid rgba(128,128,128,.15);">
                    <div>
                        <div style="font-weight:600;">{{ $format((int) $claim->remaining_micros) }}</div>
                        <div style="font-size:.75rem;opacity:.7;">{{ $claim->reason }}</div>
                    </div>
                    <div style="font-size:.8rem;text-align:right;">{{ $claim->source_type }}</div>
                </div>
            @empty
                <p style="opacity:.7;">No open claims.</p>
            @endforelse
            <p style="font-size:.75rem;opacity:.65;margin-top:.5rem;">Claims are offset against future credits; the wallet never goes negative.</p>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">Open top-ups</x-slot>
            @forelse($topups as $topup)
                <div style="display:flex;justify-content:space-between;gap:1rem;padding:.4rem 0;border-bottom:1px solid rgba(128,128,128,.15);">
                    <div>
                        <div style="font-weight:600;">#{{ $topup->id }} · {{ $formatRequestAmount($topup) }}</div>
                        <div style="font-size:.75rem;opacity:.7;">{{ $format((int) $topup->coins_micros) }} · {{ $topup->method }}</div>
                    </div>
                    <div style="font-size:.8rem;">{{ $topup->status }}</div>
                </div>
            @empty
                <p style="opacity:.7;">No top-ups.</p>
            @endforelse
            <div style="margin-top:.75rem;">
                <a href="{{ \CoinSystem\Filament\App\Pages\Topups::getUrl(panel: 'app') }}" style="text-decoration:underline;">Top up coins</a>
            </div>
        </x-filament::section>
    </div>

    <x-filament::section>
        <x-slot name="heading">Your servers</x-slot>
        @forelse($servers as $row)
            <div style="display:flex;flex-wrap:wrap;justify-content:space-between;gap:1rem;padding:.65rem 0;border-bottom:1px solid rgba(128,128,128,.15);">
                <div>
                    <div style="font-weight:600;">{{ $row['server']->name }}</div>
                    <div style="font-size:.8rem;opacity:.7;">
                        @if($row['hourly'] !== null)
                            {{ $format($row['hourly']) }} / hour · {{ $format($row['daily']) }} / day
                        @else
                            No current Wings usage measurement
                        @endif
                    </div>
                </div>
                <div style="display:flex;align-items:center;gap:.75rem;">
                    <span style="font-size:.8rem;">{{ $row['state']?->status ?? 'active' }}</span>
                    @if($row['state']?->status === 'payment_suspended')
                        <button type="button" wire:click="unlockServer({{ $row['server']->id }})" wire:loading.attr="disabled" wire:loading.class="coin-btn-loading" style="padding:.4rem .7rem;border-radius:.4rem;background:rgba(34,197,94,.15);">Unlock manually</button>
                    @endif
                </div>
            </div>
        @empty
            <p style="opacity:.7;">No servers.</p>
        @endforelse
    </x-filament::section>
</x-filament-panels::page>
