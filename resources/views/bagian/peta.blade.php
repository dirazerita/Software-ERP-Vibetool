{{-- Peta sederhana tanpa layanan luar. $awal: lat, lng. $titik: baris berisi lat, lng, name, position, status --}}
@php
    $ada = collect($titik)->filter(fn ($t) => $t['lat'] && $t['lng'])->values();
    $semua = $ada->map(fn ($t) => [(float) $t['lat'], (float) $t['lng']]);
    $awal['lat'] && $semua->prepend([(float) $awal['lat'], (float) $awal['lng']]);
    $skala = $semua->isNotEmpty() ? cos(deg2rad($semua->avg(0))) : 1;
    $x = $semua->map(fn ($p) => $p[1] * $skala);
    $y = $semua->map(fn ($p) => -$p[0]);
    $lebar = max(($x->max() ?? 0) - ($x->min() ?? 0), (($y->max() ?? 0) - ($y->min() ?? 0)) * 2, 0.002);
    $f = 640 / $lebar;
    $px = $semua->map(fn ($p, $i) => [round(40 + ($x[$i] - $x->min()) * $f + (640 - ($x->max() - $x->min()) * $f) / 2, 1), round(30 + ($y[$i] - $y->min()) * $f + (320 - ($y->max() - $y->min()) * $f) / 2, 1)]);
@endphp
@if ($semua->count() > 1)
<section class="erp-bidang"><svg viewBox="0 0 720 380" class="erp-peta" role="img" aria-label="Peta urutan rute">
    <polyline points="{{ $px->push($awal['lat'] ? $px[0] : null)->filter()->map(fn ($p) => implode(',', $p))->implode(' ') }}" />
    @if ($awal['lat'])<rect x="{{ $px[0][0] - 9 }}" y="{{ $px[0][1] - 9 }}" width="18" height="18" rx="4" />@endif
    @foreach ($ada as $i => $t)@php($p = $px[$i + ($awal['lat'] ? 1 : 0)])<g class="{{ $t['status'] ?? '' }}"><title>{{ $t['name'] }}</title><circle cx="{{ $p[0] }}" cy="{{ $p[1] }}" r="12" /><text x="{{ $p[0] }}" y="{{ $p[1] + 4.5 }}">{{ $t['position'] ?: $i + 1 }}</text></g>@endforeach
</svg></section>
@endif
