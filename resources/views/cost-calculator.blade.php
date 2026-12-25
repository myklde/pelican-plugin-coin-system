<x-filament-panels::page>
    <x-filament::section>
        <x-slot name="heading">Actual usage from Wings</x-slot>
        <x-slot name="description">
            Costs are based on actual resource usage, not allocated server limits. You only pay for the CPU, RAM and storage your server actually uses.
        </x-slot>

        @if($servers->isEmpty())
            <div style="padding:1rem;border-radius:.75rem;border:1px dashed rgba(128,128,128,.3);background:rgba(128,128,128,.04);font-size:.9rem;opacity:.8;">
                No servers are assigned to your account.
            </div>
        @else
            <label style="display:block;max-width:420px;margin-bottom:1rem;">
                <span style="display:block;font-size:.8rem;margin-bottom:.3rem;">Server</span>
                <select wire:model.live="serverId" style="width:100%;padding:.5rem;border-radius:.5rem;border:1px solid rgba(128,128,128,.35);background:transparent;color:inherit;">
                    @foreach($servers as $server)
                        <option value="{{ $server->id }}">{{ $server->name }}</option>
                    @endforeach
                </select>
            </label>

            <p style="margin:-.25rem 0 1rem;font-size:.78rem;opacity:.65;">
                Period costs use the tariff effective at the end of the period. Historical charge rows keep their original price snapshots.
            </p>

            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:1rem;">
                @foreach($periods as $key => $period)
                    @php
                        $summary = $period['summary'];
                        $aggregate = $summary['aggregate'];
                        $quote = $summary['quote'];
                        $complete = $summary['complete'] ?? false;
                        $coverage = (int) ($summary['coverage_percent'] ?? 0);
                    @endphp
                    <div style="padding:1rem;border-radius:.85rem;border:1px solid rgba(128,128,128,.18);background:rgba(128,128,128,.05);">
                        <div style="display:flex;align-items:start;justify-content:space-between;gap:.75rem;">
                            <div>
                                <div style="font-size:.8rem;font-weight:600;opacity:.75;">{{ $period['label'] }}</div>
                                <div style="font-size:.72rem;opacity:.55;">{{ $period['window'] }}</div>
                            </div>
                            @if($summary['has_data'])
                                <span style="padding:.2rem .5rem;border-radius:999px;font-size:.7rem;white-space:nowrap;background:{{ $complete ? 'rgba(34,197,94,.12)' : 'rgba(245,158,11,.14)' }};">
                                    {{ $complete ? 'Complete period' : 'Partial: ' . $coverage . '%' }}
                                </span>
                            @endif
                        </div>

                        <div style="font-size:1.7rem;font-weight:700;line-height:1.2;margin-top:.55rem;">
                            {{ $format((int) $quote['total_micros']) }}
                        </div>
                        <div style="font-size:.72rem;opacity:.55;margin-bottom:.8rem;">
                            @if($summary['has_data'])
                                Measured {{ (int) $summary['covered_seconds'] }}s of {{ (int) $summary['target_seconds'] }}s
                            @else
                                No measured usage for this period
                            @endif
                        </div>

                        @if($summary['has_data'])
                            <div style="display:grid;gap:.55rem;">
                                <div style="display:flex;align-items:center;justify-content:space-between;gap:.75rem;padding:.5rem .6rem;border-radius:.55rem;background:rgba(59,130,246,.07);">
                                    <div>
                                        <div style="font-size:.76rem;font-weight:600;">⚡ CPU</div>
                                        <div style="font-size:.72rem;opacity:.7;">Average {{ $formatCpu((int) $aggregate['cpu_milli_percent_avg']) }}%</div>
                                    </div>
                                    <div style="font-size:.8rem;font-weight:600;white-space:nowrap;">{{ $format((int) $quote['cpu_charge_micros']) }}</div>
                                </div>
                                <div style="display:flex;align-items:center;justify-content:space-between;gap:.75rem;padding:.5rem .6rem;border-radius:.55rem;background:rgba(168,85,247,.07);">
                                    <div>
                                        <div style="font-size:.76rem;font-weight:600;">🧠 RAM</div>
                                        <div style="font-size:.72rem;opacity:.7;">Average {{ $formatBytes((int) $aggregate['memory_bytes_avg']) }}</div>
                                    </div>
                                    <div style="font-size:.8rem;font-weight:600;white-space:nowrap;">{{ $format((int) $quote['memory_charge_micros']) }}</div>
                                </div>
                                <div style="display:flex;align-items:center;justify-content:space-between;gap:.75rem;padding:.5rem .6rem;border-radius:.55rem;background:rgba(16,185,129,.07);">
                                    <div>
                                        <div style="font-size:.76rem;font-weight:600;">💾 Storage</div>
                                        <div style="font-size:.72rem;opacity:.7;">Average {{ $formatBytes((int) $aggregate['disk_bytes_avg']) }}</div>
                                    </div>
                                    <div style="font-size:.8rem;font-weight:600;white-space:nowrap;">{{ $format((int) $quote['disk_charge_micros']) }}</div>
                                </div>
                            </div>

                            @if(! $summary['billable'])
                                <div style="margin-top:.7rem;font-size:.72rem;opacity:.65;">
                                    This server is suspended or frozen, so no cost is accrued while that state is active.
                                </div>
                            @elseif(! $complete)
                                <div style="margin-top:.7rem;font-size:.72rem;opacity:.65;">
                                    Only measured intervals are included. No average or cost is invented for missing measurements.
                                </div>
                            @endif
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Manual what-if estimate</x-slot>
        <x-slot name="description">
            Enter usage manually to preview the same actual-usage pricing formula. This does not charge your wallet.
        </x-slot>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:1rem;">
            <label>
                <span style="display:block;font-size:.85rem;margin-bottom:.35rem;">⚡ CPU usage (%)</span>
                <input type="number" min="0" step="0.1" wire:model.live.debounce.400ms="cpu" style="width:100%;padding:.5rem;border-radius:.5rem;border:1px solid rgba(128,128,128,.35);background:transparent;color:inherit;">
                <span style="display:block;font-size:.7rem;opacity:.6;margin-top:.25rem;">100% = one full core, 200% = two cores.</span>
            </label>
            <label>
                <span style="display:block;font-size:.85rem;margin-bottom:.35rem;">🧠 RAM used (MiB)</span>
                <input type="number" min="0" wire:model.live.debounce.400ms="memory" style="width:100%;padding:.5rem;border-radius:.5rem;border:1px solid rgba(128,128,128,.35);background:transparent;color:inherit;">
            </label>
            <label>
                <span style="display:block;font-size:.85rem;margin-bottom:.35rem;">💾 SSD used (MiB)</span>
                <input type="number" min="0" wire:model.live.debounce.400ms="disk" style="width:100%;padding:.5rem;border-radius:.5rem;border:1px solid rgba(128,128,128,.35);background:transparent;color:inherit;">
            </label>
        </div>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:1rem;margin-top:1.5rem;">
            <div style="padding:1rem;border-radius:.75rem;border:1px solid rgba(128,128,128,.18);background:rgba(128,128,128,.05);">
                <div style="font-size:.75rem;opacity:.7;">Cost / hour</div>
                <div style="font-size:1.4rem;font-weight:700;">{{ $format($hourly) }}</div>
            </div>
            <div style="padding:1rem;border-radius:.75rem;border:1px solid rgba(128,128,128,.18);background:rgba(128,128,128,.05);">
                <div style="font-size:.75rem;opacity:.7;">Cost / day</div>
                <div style="font-size:1.4rem;font-weight:700;">{{ $format($daily) }}</div>
            </div>
            <div style="padding:1rem;border-radius:.75rem;border:1px solid rgba(128,128,128,.18);background:rgba(128,128,128,.05);">
                <div style="font-size:.75rem;opacity:.7;">Cost per minute</div>
                <div style="font-size:1.4rem;font-weight:700;">{{ $format((int) $quote['total_micros']) }}</div>
                <div style="font-size:.72rem;opacity:.65;margin-top:.25rem;">
                    RAM {{ $format((int) $quote['memory_charge_micros']) }} ·
                    CPU {{ $format((int) $quote['cpu_charge_micros']) }} ·
                    SSD {{ $format((int) $quote['disk_charge_micros']) }}
                </div>
            </div>
        </div>

        <p style="margin-top:1rem;font-size:.82rem;opacity:.7;">
            The preview uses the current effective tariff for the selected server, or the default tariff when no
            server is selected. Real charges use the time-weighted Wings measurements collected during each minute.
        </p>
    </x-filament::section>
</x-filament-panels::page>
