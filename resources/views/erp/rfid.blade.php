@php($n = fn ($v) => \App\Support\Rp::n($v, 2))
<x-filament-panels::page>
    <div class="space-y-4" @if ($alat) wire:poll.3s @endif>
        <section class="erp-bidang erp-isi space-y-3 text-sm">
            <div class="flex flex-wrap items-end gap-3">
                <label><span class="erp-label">Gudang</span><select class="erp-input" wire:model.live="gudang">@foreach ($gudangs as $id => $g)<option value="{{ $id }}">{{ $g }}</option>@endforeach</select></label>
                @if ($pembacas->isNotEmpty())<label><span class="erp-label">Pembaca</span><select class="erp-input" wire:model.live="alat"><option value="">Tempel kode sendiri</option>@foreach ($pembacas as $id => $g)<option value="{{ $id }}">{{ $g }}</option>@endforeach</select></label>@endif
                <button type="button" class="erp-tombol" wire:click="ulang">Ulang dari awal</button>
            </div>
            <label class="block"><span class="erp-label">Kode yang terbaca</span><textarea class="erp-input" rows="3" wire:model.live.debounce.500ms="kode"></textarea></label>
        </section>
        @if ($hasil)
            <section class="erp-bidang">
                <div class="erp-kepala"><h2>{{ $terbaca }} tag terbaca</h2><button type="button" class="erp-tombol utama" wire:click="opname" wire:loading.attr="disabled">Buat draf opname</button></div>
                @if ($hasil['baris'])<div class="erp-gulung"><table class="erp-tabel"><thead><tr><th>Produk</th><th>Lot/seri</th><th class="kanan">Terbaca</th><th class="kanan">Terpasang tag</th><th class="kanan">Stok</th><th class="kanan">Selisih</th></tr></thead><tbody>@foreach ($hasil['baris'] as $r)<tr><td>{{ $r['nama'] }}</td><td>{{ $r['lot'] }}</td><td class="kanan">{{ $n($r['terbaca']) }}</td><td class="kanan">{{ $n($r['tag']) }}</td><td class="kanan">{{ $n($r['stok']) }}</td><td class="kanan {{ abs($r['terbaca'] - $r['stok']) > 0.0001 ? 'erp-buruk' : '' }}">{{ $n($r['terbaca'] - $r['stok']) }}</td></tr>@endforeach</tbody></table></div>@endif
                <p class="erp-isi erp-redup erp-kecil">Tidak terbaca {{ count($hasil['hilang']) }} tag. Tidak dikenal {{ count($hasil['asing']) }} tag.</p>
                @if ($hasil['asing'])<details class="erp-isi text-sm"><summary>Lihat kode yang tidak dikenal</summary><p class="mt-2 break-all">{{ implode(', ', array_slice($hasil['asing'], 0, 100)) }}</p></details>@endif
            </section>
        @endif
    </div>
</x-filament-panels::page>
