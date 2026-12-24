@php
    // $g: ['jenis' => batang|garis, 'label' => [...], 'seri' => [nama => [nilai]]]
    use App\Support\Rp;
    $fmt = ($g['uang'] ?? true) ? fn ($v) => Rp::short($v) : fn ($v) => Rp::n($v, 1);
    $label = array_values($g['label']);
    $seri = array_slice($g['seri'], 0, 6, true);
    $warna = fn ($i) => 'var(--erp-seri-'.($i + 1).')';
    $semua = array_merge([0], ...array_map('array_values', array_values($seri)));
    $lo = min($semua);
    $hi = max($semua);
    // Batas skala dibulatkan ke angka yang enak dibaca.
    $langkah = function ($rentang) {
        $kasar = max($rentang, 1) / 4;
        $p = 10 ** floor(log10($kasar));
        foreach ([1, 2, 2.5, 5, 10] as $m) {
            if ($m * $p >= $kasar) {
                return $m * $p;
            }
        }
    };
    $st = $langkah($hi - $lo);
    $bawah = floor($lo / $st) * $st;
    $atas = max(ceil($hi / $st) * $st, $bawah + $st);
    $r = $atas - $bawah;
    $y = fn ($v) => round(($v - $bawah) / $r * 100, 3);
    $n = max(1, count($label));
    $waktu = $g['jenis'] === 'garis' || ($label && preg_match('/^\d{4}-\d{2}/', (string) $label[0]));
    $singkat = function ($t) {
        return preg_match('/^(\d{4})-(\d{2})(-\d{2})?$/', (string) $t, $m) ? \Carbon\Carbon::parse($t.(isset($m[3]) ? '' : '-01'))->translatedFormat(isset($m[3]) ? 'j M' : 'M y') : $t;
    };
    $tiap = (int) ceil($n / 12);
@endphp
<figure class="erp-grafik" role="group" aria-label="{{ $judul ?? 'Grafik' }}">
    @if (count($seri) > 1)
        <div class="erp-legenda">@foreach (array_keys($seri) as $i => $nama)<span><i style="background:{{ $warna($i) }}"></i>{{ $nama }}</span>@endforeach</div>
    @endif
    @if ($waktu)
        <div class="erp-bidang-grafik">
            @for ($v = $bawah; $v <= $atas + $st / 10; $v += $st)
                <div class="skala" style="bottom:{{ $y($v) }}%"><span>{{ $v == 0 ? '0' : $fmt($v) }}</span></div>
            @endfor
            @if ($g['jenis'] === 'garis')
                <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                    @foreach (array_values($seri) as $i => $nilai)
                        <polyline fill="none" stroke="{{ $warna($i) }}" stroke-width="2" vector-effect="non-scaling-stroke" stroke-linejoin="round" stroke-linecap="round" points="{{ collect(array_values($nilai))->map(fn ($v, $k) => $v === null ? '' : round(($k + .5) / $n * 100, 3).','.(100 - $y($v)))->filter()->implode(' ') }}" />
                    @endforeach
                </svg>
            @endif
            @foreach ($label as $k => $t)
                <div class="pita @if ($k < 2) awal @elseif ($k > $n - 3) akhir @endif" tabindex="0" style="left:{{ round($k / $n * 100, 3) }}%;width:{{ round(100 / $n, 3) }}%" aria-label="{{ $singkat($t) }}: @foreach ($seri as $nama => $nilai){{ $nama }} {{ Rp::n($nilai[$k] ?? 0) }}@if (! $loop->last), @endif @endforeach">
                    @if ($g['jenis'] !== 'garis')
                        @foreach (array_values($seri) as $i => $nilai)
                            @php($v = (float) ($nilai[$k] ?? 0)) @php($w = 70 / count($seri))
                            <i class="batang" style="left:calc({{ 15 + $i * $w }}% + 1px);width:calc({{ $w }}% - 2px);background:{{ $warna($i) }};bottom:{{ min($y(0), $y($v)) }}%;height:{{ abs($y($v) - $y(0)) }}%;border-radius:{{ $v < 0 ? '0 0 4px 4px' : '4px 4px 0 0' }}"></i>
                        @endforeach
                    @endif
                    <div class="erp-keterangan"><strong>{{ $singkat($t) }}</strong>@foreach ($seri as $nama => $nilai)@if (($nilai[$k] ?? null) !== null)<br>{{ $nama }}: {{ Rp::n($nilai[$k]) }}@endif @endforeach</div>
                </div>
            @endforeach
        </div>
        <div class="erp-sumbu" aria-hidden="true">@foreach ($label as $k => $t)@if ($k % $tiap === 0)<span style="left:{{ round(($k + .5) / $n * 100, 3) }}%">{{ $singkat($t) }}</span>@endif @endforeach</div>
    @else
        @php($maks = max(1, max(array_map('abs', $semua))))
        @foreach ($label as $k => $t)
            <div class="erp-baris-batang" tabindex="0">
                <span title="{{ $t }}">{{ $t }}</span>
                <div class="jalur">
                    @foreach (array_values($seri) as $i => $nilai)
                        @php($v = (float) ($nilai[$k] ?? 0))
                        <div class="isi"><i style="width:{{ round(abs($v) / $maks * 78, 2) }}%;background:{{ $warna($i) }}"></i>@if ($i === 0 || count($seri) <= 2)<span>{{ $fmt($v) }}</span>@endif</div>
                    @endforeach
                </div>
                <div class="erp-keterangan"><strong>{{ $t }}</strong>@foreach ($seri as $nama => $nilai)@if (($nilai[$k] ?? null) !== null)<br>{{ $nama }}: {{ Rp::n($nilai[$k]) }}@endif @endforeach</div>
            </div>
        @endforeach
    @endif
</figure>
