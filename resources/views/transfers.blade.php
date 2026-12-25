<x-filament-panels::page>
    @include('coin-system::partials.action-ui')
    @if(!$transfersEnabled)
        <div style="margin-bottom:1rem;padding:.75rem 1rem;border-radius:.5rem;background:rgba(239,68,68,.12);">
            Transfers are globally disabled.
        </div>
    @endif

    <x-filament::section>
        <x-slot name="heading">Transfer coins</x-slot>
        <p style="font-size:.85rem;opacity:.75;margin-bottom:1rem;">Available: {{ $format($balances['available']) }}. No fee. Bonus coins are consumed first; the recipient receives regular coins.</p>
        @if($minimumTransfer > 0)
            <p style="font-size:.85rem;margin-bottom:1rem;">Minimum transfer amount: <strong>{{ $format($minimumTransfer) }}</strong>.</p>
        @endif

        <form wire:submit="submit" style="display:grid;gap:1rem;max-width:520px;">
            <label>
                <span style="display:block;font-size:.8rem;margin-bottom:.3rem;">Recipient (username or email)</span>
                <input type="text" wire:model="recipient" required style="width:100%;padding:.5rem;border-radius:.4rem;border:1px solid rgba(128,128,128,.35);background:transparent;color:inherit;">
            </label>
            <label>
                <span style="display:block;font-size:.8rem;margin-bottom:.3rem;">Amount (coins)</span>
                <input type="text" wire:model="amount" inputmode="decimal" required style="width:100%;padding:.5rem;border-radius:.4rem;border:1px solid rgba(128,128,128,.35);background:transparent;color:inherit;">
            </label>
            <label>
                <span style="display:block;font-size:.8rem;margin-bottom:.3rem;">Note (optional)</span>
                <input type="text" wire:model="note" maxlength="255" style="width:100%;padding:.5rem;border-radius:.4rem;border:1px solid rgba(128,128,128,.35);background:transparent;color:inherit;">
            </label>
            <button type="submit" wire:loading.attr="disabled" wire:loading.class="coin-btn-loading" style="padding:.6rem 1rem;border-radius:.5rem;background:rgba(59,130,246,.2);font-weight:600;">Transfer</button>
        </form>
    </x-filament::section>
</x-filament-panels::page>
