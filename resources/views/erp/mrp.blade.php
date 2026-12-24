<x-filament-panels::page>
    <div class="space-y-4">
        <div class="erp-bidang erp-isi flex flex-wrap items-center gap-3">
            <button type="button" class="erp-tombol utama" wire:click="hitung" wire:loading.attr="disabled">Hitung kebutuhan</button>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="ramalan"> Sertakan ramalan penjualan</label>
            <span class="erp-redup erp-kecil">Pesanan pelanggan, stok minimum, dan resep dihitung jadi usulan produksi dan pembelian.</span>
        </div>
        <section class="erp-bidang">
            <div class="erp-kepala"><h2>{{ $usulan->count() }} usulan</h2>@if ($usulan->isNotEmpty())<div class="flex gap-2"><button type="button" class="erp-tombol" wire:click="semua">{{ $pilih ? 'Kosongkan pilihan' : 'Pilih semua' }}</button><button type="button" class="erp-tombol utama" wire:click="terima">Jadikan pesanan</button></div>@endif</div>
            @if ($usulan->isEmpty())
                <p class="erp-kosong">Belum ada usulan. Klik Hitung kebutuhan untuk memeriksa kekurangan.</p>
            @else
                <div class="erp-gulung"><table class="erp-tabel"><thead><tr><th></th><th>Jenis</th><th>Barang</th><th class="kanan">Jumlah</th><th>Mulai/pesan</th><th>Dibutuhkan</th><th>Alasan</th><th>Pemasok</th></tr></thead><tbody>
                    @foreach ($usulan as $u)
                        <tr wire:key="u{{ $u->id }}"><td><input type="checkbox" wire:model.live="pilih" value="{{ $u->id }}" aria-label="Pilih usulan {{ $u->product?->name }}"></td><td><span class="erp-lencana {{ $u->kind === 'produksi' ? 'baik' : 'awas' }}">{{ ucfirst($u->kind) }}</span></td><td>{{ $u->product?->name }}</td><td class="kanan">{{ \App\Support\Rp::n($u->qty) }} {{ $u->product?->unit?->name }}</td><td class="{{ $u->order_date && $u->order_date < now()->startOfDay() ? 'erp-buruk' : '' }}">{{ $u->order_date?->format('d/m/Y') }}</td><td>{{ $u->need_date?->format('d/m/Y') }}</td><td>{{ $u->reason }}</td><td>{{ $u->product?->vendor?->name }}</td></tr>
                    @endforeach
                </tbody></table></div>
            @endif
        </section>
        @if ($riwayat->isNotEmpty())
            <section class="erp-bidang"><div class="erp-kepala"><h2>Terakhir dijadikan pesanan</h2></div><ul class="erp-isi space-y-1 text-sm">@foreach ($riwayat as $r)<li>{{ $r->product?->name }}, {{ \App\Support\Rp::n($r->qty) }} <span class="erp-redup">{{ $r->reference }}</span></li>@endforeach</ul></section>
        @endif
    </div>
</x-filament-panels::page>
