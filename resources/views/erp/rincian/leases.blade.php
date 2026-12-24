@php($p = \App\Services\BookService::lease($r)) @php($n = fn ($v) => \App\Support\Rp::n($v))
<section class="erp-bidang"><div class="erp-kepala"><h2>Hitungan aset hak guna</h2></div>
    <div class="erp-isi grid gap-4 text-sm sm:grid-cols-2"><p><span class="erp-redup">Aset hak guna</span><br><b class="text-lg font-semibold">{{ \App\Support\Rp::f($p['aset']) }}</b></p><p><span class="erp-redup">Liabilitas sewa di awal</span><br><b class="text-lg font-semibold">{{ \App\Support\Rp::f($p['awal']) }}</b></p></div>
    <div class="erp-gulung max-h-96 overflow-y-auto"><table class="erp-tabel"><thead><tr><th>Bulan</th><th class="kanan">Dibayar</th><th class="kanan">Bunga</th><th class="kanan">Penyusutan</th><th class="kanan">Sisa liabilitas</th></tr></thead><tbody>
        @foreach ($p['baris'] as $i => $b)@php($lalu = $p['baris'][$i - 1] ?? ['sewa' => 0, 'bunga' => 0, 'susut' => 0])<tr><td>{{ $r->starts_at->copy()->startOfMonth()->addMonths($i - 1)->translatedFormat('M Y') }}</td><td class="kanan">{{ $n($b['sewa'] - $lalu['sewa']) }}</td><td class="kanan">{{ $n($b['bunga'] - $lalu['bunga']) }}</td><td class="kanan">{{ $n($b['susut'] - $lalu['susut']) }}</td><td class="kanan">{{ $n($b['sisa']) }}</td></tr>@endforeach
    </tbody></table></div>
</section>
