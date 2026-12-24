<div class="border-t border-[var(--erp-garis)] pt-3" wire:key="d{{ $d->id }}">
    <div class="flex flex-wrap items-center justify-between gap-2"><a class="font-semibold" href="{{ \App\Filament\Resources\Manufaktur\IotDeviceResource::getUrl('view', ['record' => $d]) }}">{{ $d->name }}</a><span class="erp-redup erp-kecil">{{ $d->last_seen_at ? ($d->online() ? 'Tersambung' : 'Terakhir '.$d->last_seen_at->format('d/m H:i')) : 'Belum pernah mengirim' }}</span></div>
    <div class="mt-2 flex flex-wrap gap-4">
        @if (isset($d->state['hitung_hari']))<div><span class="erp-redup erp-kecil">Hasil hari ini</span><br><b class="text-lg font-semibold">{{ \App\Support\Rp::n($d->state['hitung_hari']) }}</b></div>@endif
        @foreach (array_diff_key($d->state ?? [], array_flip($sembunyi)) as $k => $v)
            @if (is_numeric($v))
                @php($s = \App\Services\IotService::series($d->id, $k)) @php($lo = $s ? min($s) : 0) @php($r = $s ? max(0.0001, max($s) - $lo) : 1)
                @php($batas = collect($d->limits ?? [])->first(fn ($l) => \Illuminate\Support\Str::snake((string) $l['ukuran']) === $k)) @php($lewat = $batas && ((is_numeric($batas['maks'] ?? null) && $v > $batas['maks']) || (is_numeric($batas['min'] ?? null) && $v < $batas['min'])))
                <div><span class="erp-redup erp-kecil">{{ ucfirst(str_replace('_', ' ', $k)) }}</span><br><b class="text-lg font-semibold {{ $lewat ? 'erp-buruk' : '' }}">{{ \App\Support\Rp::n($v, 1) }}</b>
                    @if (count($s) > 2)<svg class="mt-1 block h-6 w-28" viewBox="0 0 100 24" preserveAspectRatio="none" aria-hidden="true"><polyline fill="none" stroke="var(--erp-seri-1)" stroke-width="2" vector-effect="non-scaling-stroke" points="{{ collect($s)->map(fn ($x, $i) => round($i / (count($s) - 1) * 100, 1).','.round(22 - ($x - $lo) / $r * 20, 1))->implode(' ') }}"/></svg>@endif</div>
            @endif
        @endforeach
    </div>
</div>
