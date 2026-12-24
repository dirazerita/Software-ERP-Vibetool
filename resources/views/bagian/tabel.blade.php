{{-- $t: judul, kolom, kanan, baris[sel, tebal, url] --}}
@php
    $isi = fn ($v, $kanan) => $kanan && is_numeric($v) ? \App\Support\Rp::n($v) : $v;
@endphp
<div class="erp-gulung">
    <table class="erp-tabel">
        <thead><tr>@foreach ($t['kolom'] as $i => $k)<th scope="col" class="{{ ($t['kanan'][$i] ?? false) ? 'kanan' : '' }}">{{ $k }}</th>@endforeach</tr></thead>
        <tbody>
            @forelse ($t['baris'] as $r)
                <tr class="{{ $r['tebal'] ? 'tebal' : '' }}">
                    @foreach ($r['sel'] as $i => $v)
                        <td class="{{ ($t['kanan'][$i] ?? false) ? 'kanan' : '' }} {{ ($t['kanan'][$i] ?? false) && is_numeric($v) && $v < 0 ? 'erp-buruk' : '' }}">@if ($i === 0 && $r['url'])<a href="{{ $r['url'] }}">{{ $v }}</a>@else{{ $isi($v, $t['kanan'][$i] ?? false) }}@endif</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($t['kolom']) }}"><p class="erp-kosong">Tidak ada data untuk saringan ini.</p></td></tr>
            @endforelse
        </tbody>
    </table>
</div>
