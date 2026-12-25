<div wire:poll.30s style="display:inline-flex;align-items:center;margin-right:.5rem;">
    <a href="{{ $url }}" title="Regular: {{ $regularDisplay }} · Bonus: {{ $bonusDisplay }}" style="display:inline-flex;align-items:center;gap:.4rem;padding:.35rem .65rem;border-radius:999px;background:{{ $frozen ? 'rgba(239,68,68,.14)' : 'rgba(59,130,246,.14)' }};color:inherit;text-decoration:none;font-size:.82rem;font-weight:600;white-space:nowrap;">
        <span aria-hidden="true">◉</span>
        <span>{{ $display }}</span>
        @if($frozen)
            <span style="font-size:.7rem;opacity:.8;">locked</span>
        @endif
    </a>
</div>
