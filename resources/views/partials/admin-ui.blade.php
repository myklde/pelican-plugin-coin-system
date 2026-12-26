<style>
    .coin-admin-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 1rem; }
    .coin-admin-card {
        border: 1px solid rgba(128,128,128,.18);
        border-radius: .9rem;
        background: rgba(128,128,128,.04);
        padding: 1rem;
        min-width: 0;
    }
    .dark .coin-admin-card { border-color: rgba(255,255,255,.10); background: rgba(255,255,255,.03); }
    .coin-admin-card--accent { background: rgba(59,130,246,.06); border-color: rgba(59,130,246,.22); }
    .coin-admin-card--warn { background: rgba(245,158,11,.07); border-color: rgba(245,158,11,.24); }
    .coin-admin-card--danger { background: rgba(239,68,68,.07); border-color: rgba(239,68,68,.24); }
    .coin-admin-card h3 { margin: 0 0 .25rem; font-size: .95rem; font-weight: 700; }
    .coin-admin-card p { margin: .25rem 0 0; font-size: .8rem; opacity: .72; line-height: 1.45; }
    .coin-admin-kicker { font-size: .72rem; letter-spacing: .02em; text-transform: uppercase; opacity: .58; font-weight: 700; }
    .coin-admin-value { font-size: 1.55rem; line-height: 1.2; font-weight: 700; margin-top: .35rem; overflow-wrap: anywhere; }
    .coin-admin-muted { font-size: .8rem; opacity: .68; line-height: 1.45; }
    .coin-admin-actions { display: flex; flex-wrap: wrap; gap: .5rem; margin: .85rem 0; }
    .coin-admin-input {
        width: 100%; padding: .45rem .55rem; border-radius: .45rem;
        border: 1px solid rgba(128,128,128,.35); background: transparent; color: inherit;
    }
    .coin-admin-input:focus { outline: 2px solid rgba(59,130,246,.35); outline-offset: 1px; }
    .coin-admin-field > span { display: block; font-size: .8rem; margin-bottom: .3rem; font-weight: 600; }
    .coin-admin-field small { display: block; font-size: .7rem; opacity: .6; margin-top: .25rem; line-height: 1.35; }
    .coin-admin-badge { display: inline-flex; align-items: center; gap: .3rem; padding: .2rem .55rem; border-radius: 999px; font-size: .72rem; font-weight: 650; white-space: nowrap; }
    .coin-admin-badge--ok { background: rgba(34,197,94,.13); color: rgb(22,163,74); }
    .coin-admin-badge--warn { background: rgba(245,158,11,.15); color: rgb(180,83,9); }
    .coin-admin-badge--danger { background: rgba(239,68,68,.14); color: rgb(185,28,28); }
    .coin-admin-badge--info { background: rgba(59,130,246,.13); color: rgb(37,99,235); }
    .dark .coin-admin-badge--ok { color: rgb(74,222,128); }
    .dark .coin-admin-badge--warn { color: rgb(251,191,36); }
    .dark .coin-admin-badge--danger { color: rgb(248,113,113); }
    .dark .coin-admin-badge--info { color: rgb(96,165,250); }
    .coin-admin-table { width: 100%; border-collapse: collapse; font-size: .84rem; }
    .coin-admin-table th { text-align: left; padding: .45rem; border-bottom: 1px solid rgba(128,128,128,.25); white-space: nowrap; }
    .coin-admin-table td { padding: .45rem; border-bottom: 1px solid rgba(128,128,128,.10); vertical-align: top; }
    .coin-admin-table tr:last-child td { border-bottom: 0; }
    .coin-admin-table-wrap { overflow-x: auto; -webkit-overflow-scrolling: touch; }
    .coin-admin-inline { display: flex; flex-wrap: wrap; gap: .75rem; align-items: center; }
    .coin-admin-divider { height: 1px; background: rgba(128,128,128,.16); margin: 1rem 0; }
    .coin-admin-preview { padding: .9rem 1rem; border-radius: .7rem; border: 1px solid rgba(128,128,128,.16); background: rgba(128,128,128,.04); font-size: .86rem; line-height: 1.6; overflow-wrap: anywhere; }
    .coin-admin-preview a { text-decoration: underline; }
    .coin-btn-loading { opacity: .55; cursor: wait; }
    button[wire\:loading][disabled] { pointer-events: none; }
</style>

@php
    $coinBillingEnabled = app(\CoinSystem\Services\Settings\SettingsRepository::class)->bool('billing.enabled', false);
@endphp
@if (! $coinBillingEnabled)
    <div style="margin-bottom:1rem;padding:.75rem 1rem;border-radius:.6rem;border:1px solid rgba(239,68,68,.35);background:rgba(239,68,68,.09);font-size:.85rem;line-height:1.45;">
        <strong>Billing is disabled.</strong> No server charges, warnings, suspensions or auto-deletions run until an administrator enables billing in Settings. Manual top-up requests and transfers remain available.
    </div>
@endif
