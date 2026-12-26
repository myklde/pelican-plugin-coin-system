<x-filament::widget>
<x-filament::section>
    <x-slot name="heading">Server usage &amp; coin cost</x-slot>
    <x-slot name="description">Actual CPU, RAM and SSD usage reported by Wings, billed by the minute.</x-slot>

    <div wire:poll.30s style="display:flex;flex-direction:column;gap:1rem;">
        @php
            $status = $state?->status ?? 'active';
            $available = is_array($usage) && ($usage['available'] ?? false);
            $stale = is_array($usage) && ($usage['stale'] ?? false);
            $sampleState = $usage['sample']->state ?? null;
            $statusText = match (true) {
                ! ($billingEnabled ?? false) => 'Billing is disabled. No server charges or suspensions are running.',
                $status === 'frozen' => 'Wallet frozen. Billing is paused and no costs are accruing.',
                $status === 'manually_suspended' => 'Manually suspended. No costs are accruing.',
                $status === 'payment_suspended' => 'Payment-suspended. Only actual SSD usage is charged.',
                $stale => 'The last Wings measurement is too old. No cost is estimated.',
                ! $available => 'Waiting for the next Wings measurement. No usage is being charged.',
                $sampleState === 'running' => 'Running. Actual CPU, RAM and SSD usage is being charged.',
                default => 'Stopped. Only actual SSD usage is charged.',
            };
            $statusTone = match (true) {
                $status === 'payment_suspended' => 'warning',
                $status === 'manually_suspended', $status === 'frozen' => 'muted',
                ! $available, $stale => 'muted',
                $sampleState === 'running' => 'success',
                default => 'info',
            };
            $toneColors = [
                'success' => ['bar' => 'rgba(34,197,94,.75)', 'dot' => 'rgb(34,197,94)', 'bg' => 'rgba(34,197,94,.10)'],
                'warning' => ['bar' => 'rgba(245,158,11,.80)', 'dot' => 'rgb(245,158,11)', 'bg' => 'rgba(245,158,11,.10)'],
                'info' => ['bar' => 'rgba(59,130,246,.75)', 'dot' => 'rgb(59,130,246)', 'bg' => 'rgba(59,130,246,.10)'],
                'muted' => ['bar' => 'rgba(107,114,128,.60)', 'dot' => 'rgb(107,114,128)', 'bg' => 'rgba(107,114,128,.10)'],
            ];
            $tone = $toneColors[$statusTone];
        @endphp

        <div style="display:flex;align-items:center;gap:.6rem;padding:.65rem .85rem;border-radius:.7rem;background:{{ $tone['bg'] }};border:1px solid rgba(128,128,128,.16);">
            <span style="width:.55rem;height:.55rem;border-radius:999px;background:{{ $tone['dot'] }};flex:none;"></span>
            <div style="font-size:.85rem;line-height:1.35;">{{ $statusText }}</div>
            @if($available && ! $stale && isset($usage['age_seconds']))
                <span style="margin-left:auto;font-size:.72rem;opacity:.65;white-space:nowrap;">Updated {{ $age((int) $usage['age_seconds']) }}</span>
            @endif
        </div>

        @if($deletion)
            <div style="padding:.85rem 1rem;border-radius:.75rem;border:1px solid rgba(245,158,11,.35);background:rgba(245,158,11,.09);">
                <div style="font-size:.8rem;font-weight:700;color:rgb(180,83,9);">Automatic deletion in: <span data-coin-deletion-deadline="{{ $deletion['deadline']->toIso8601String() }}">{{ $deletion['text'] }}</span></div>
                <div style="font-size:.75rem;opacity:.72;margin-top:.3rem;line-height:1.45;">Please add sufficient coins to your wallet before the deadline to prevent deletion.</div>
            </div>
                @endif

        @if($available && $quote)
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:.85rem;">
                <div style="padding:1rem;border-radius:.8rem;border:1px solid rgba(128,128,128,.18);background:rgba(128,128,128,.05);">
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:.75rem;">
                        <div style="font-size:.8rem;font-weight:600;opacity:.75;">⚡ CPU</div>
                        <div style="font-size:.72rem;opacity:.55;">{{ $assigned['cpu_percent'] > 0 ? $assigned['cpu_percent'] . '% assigned' : 'no limit' }}</div>
                    </div>
                    <div style="font-size:1.75rem;font-weight:700;line-height:1.2;margin-top:.45rem;">{{ $formatCpu((int) ($usage['usage']['cpu_milli_percent_avg'] ?? 0)) }}%</div>
                    <div style="font-size:.75rem;opacity:.65;margin-bottom:.65rem;">actual usage · 100% = one full core</div>
                    <div style="height:.45rem;border-radius:999px;background:rgba(128,128,128,.20);overflow:hidden;">
                        <div style="height:100%;width:{{ $bars['cpu'] }}%;border-radius:999px;background:{{ $toneColors['info']['bar'] }};"></div>
                    </div>
                </div>

                <div style="padding:1rem;border-radius:.8rem;border:1px solid rgba(128,128,128,.18);background:rgba(128,128,128,.05);">
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:.75rem;">
                        <div style="font-size:.8rem;font-weight:600;opacity:.75;">🧠 RAM</div>
                        <div style="font-size:.72rem;opacity:.55;">{{ $formatBytes($assigned['memory_bytes']) }} assigned</div>
                    </div>
                    <div style="font-size:1.75rem;font-weight:700;line-height:1.2;margin-top:.45rem;">{{ $formatBytes((int) ($usage['usage']['memory_bytes_avg'] ?? 0)) }}</div>
                    <div style="font-size:.75rem;opacity:.65;margin-bottom:.65rem;">actually used memory</div>
                    <div style="height:.45rem;border-radius:999px;background:rgba(128,128,128,.20);overflow:hidden;">
                        <div style="height:100%;width:{{ $bars['memory'] }}%;border-radius:999px;background:rgba(168,85,247,.70);"></div>
                    </div>
                </div>

                <div style="padding:1rem;border-radius:.8rem;border:1px solid rgba(128,128,128,.18);background:rgba(128,128,128,.05);">
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:.75rem;">
                        <div style="font-size:.8rem;font-weight:600;opacity:.75;">💾 SSD</div>
                        <div style="font-size:.72rem;opacity:.55;">{{ $formatBytes($assigned['disk_bytes']) }} assigned</div>
                    </div>
                    <div style="font-size:1.75rem;font-weight:700;line-height:1.2;margin-top:.45rem;">{{ $formatBytes((int) ($usage['usage']['disk_bytes_avg'] ?? 0)) }}</div>
                    <div style="font-size:.75rem;opacity:.65;margin-bottom:.65rem;">actually used storage</div>
                    <div style="height:.45rem;border-radius:999px;background:rgba(128,128,128,.20);overflow:hidden;">
                        <div style="height:100%;width:{{ $bars['disk'] }}%;border-radius:999px;background:rgba(16,185,129,.70);"></div>
                    </div>
                </div>

                <div style="padding:1rem;border-radius:.8rem;border:1px solid rgba(128,128,128,.18);background:rgba(128,128,128,.05);">
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:.75rem;">
                        <div style="font-size:.8rem;font-weight:600;opacity:.75;">🪙 Coins</div>
                        <div style="font-size:.72rem;opacity:.55;">available</div>
                    </div>
                    <div style="font-size:1.75rem;font-weight:700;line-height:1.2;margin-top:.45rem;">{{ $format((int) $balance['available']) }}</div>
                    <div style="font-size:.75rem;opacity:.65;">current wallet balance</div>
                </div>
            </div>

            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:.85rem;">
                <div style="padding:.85rem 1rem;border-radius:.7rem;border:1px solid rgba(128,128,128,.16);">
                    <div style="font-size:.75rem;opacity:.65;">Estimated cost / hour</div>
                    <div style="font-size:1.2rem;font-weight:700;margin-top:.2rem;">{{ $format((int) $hourly) }}</div>
                    <div style="font-size:.7rem;opacity:.55;margin-top:.2rem;">at the current measured usage</div>
                </div>
                <div style="padding:.85rem 1rem;border-radius:.7rem;border:1px solid rgba(128,128,128,.16);">
                    <div style="font-size:.75rem;opacity:.65;">Estimated cost / day</div>
                    <div style="font-size:1.2rem;font-weight:700;margin-top:.2rem;">{{ $format((int) $daily) }}</div>
                    <div style="font-size:.7rem;opacity:.55;margin-top:.2rem;">at the current measured usage</div>
                </div>
                <div style="padding:.85rem 1rem;border-radius:.7rem;border:1px solid rgba(128,128,128,.16);">
                    <div style="font-size:.75rem;opacity:.65;">Last billed minute</div>
                    <div style="font-size:1.2rem;font-weight:700;margin-top:.2rem;">{{ $lastCharge ? $format((int) $lastCharge->total_micros) : '—' }}</div>
                    <div style="font-size:.7rem;opacity:.55;margin-top:.2rem;">
                        @if($lastCharge)
                            {{ $lastCharge->minute_at?->format('Y-m-d H:i') }} UTC · {{ (int) $lastCharge->billed_seconds }}s measured
                        @else
                            no charge recorded yet
                        @endif
                    </div>
                </div>
            </div>
        @else
            <div style="padding:1.25rem;border-radius:.8rem;border:1px dashed rgba(128,128,128,.30);background:rgba(128,128,128,.04);font-size:.9rem;opacity:.8;">
                No current Wings measurement is available. The server is not charged without real usage data.
            </div>
        @endif

        @if($lastCharge && (int) $lastCharge->sample_count > 0)
            <div style="font-size:.72rem;opacity:.55;">
                Last charge basis: {{ (int) $lastCharge->sample_count }} sample(s),
                {{ (int) $lastCharge->cpu_seconds }}s CPU,
                {{ (int) $lastCharge->memory_seconds }}s RAM,
                {{ (int) $lastCharge->disk_seconds }}s SSD.
            </div>
        @endif
    </div>
</x-filament::section>
</x-filament::widget>
