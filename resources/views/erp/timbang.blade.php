@php($n = fn ($v) => \App\Support\Rp::n($v, 3))
<x-filament-panels::page>
    <div class="grid gap-4 lg:grid-cols-2">
        <section class="erp-bidang">
            <div class="erp-kepala"><h2>Timbang</h2><select class="erp-input !w-52" aria-label="Cara timbang" wire:model.live="cara"><option value="barang">Barang, sekali timbang</option><option value="kendaraan">Kendaraan, dua kali timbang</option></select></div>
            <div class="erp-isi space-y-3 text-sm">
                <div x-data="{
                    buka: false, bacaan: '', alat: null,
                    async sambung() {
                        if (! ('serial' in navigator)) { this.bacaan = 'Peramban ini belum bisa membaca timbangan USB. Pakai Chrome atau Edge di komputer.'; return }
                        try {
                            this.alat = await navigator.serial.requestPort(); await this.alat.open({ baudRate: 9600 }); this.buka = true; let sisa = ''
                            const r = this.alat.readable.pipeThrough(new TextDecoderStream()).getReader(); let lama = 0
                            while (true) { const { value, done } = await r.read(); if (done) break; sisa += value; const b = sisa.split(/[\r\n]+/); sisa = b.pop(); const t = b.filter(Boolean).pop(); if (t && Date.now() - lama > 400) { lama = Date.now(); const w = await $wire.bacaBaris(t); if (w) { this.bacaan = w.berat + ' ' + w.satuan + (w.stabil ? '' : ' (belum stabil)'); if (w.stabil) $wire.berat = String(w.berat) } } }
                        } catch (e) { this.bacaan = 'Timbangan tidak tersambung.' } finally { this.buka = false }
                    }
                }">
                    <label class="block"><span class="erp-label">Berat (kg)</span><input class="erp-input !text-2xl !font-semibold" type="number" min="0" step="any" inputmode="decimal" wire:model="berat"></label>
                    <div class="mt-2 flex flex-wrap items-center gap-2"><button type="button" class="erp-tombol" x-on:click="sambung" x-show="! buka">Sambungkan timbangan USB</button>
                        @if ($timbangan->isNotEmpty())<select class="erp-input !w-44" aria-label="Timbangan" wire:model="alat"><option value="">Pilih timbangan</option>@foreach ($timbangan as $id => $t)<option value="{{ $id }}">{{ $t }}</option>@endforeach</select><button type="button" class="erp-tombol" wire:click="bacaAlat">Ambil berat</button>@endif
                        <span class="erp-redup erp-kecil" x-text="bacaan" role="status"></span></div>
                </div>
                @if ($cara === 'barang')<label class="block"><span class="erp-label">Berat wadah (kg)</span><input class="erp-input" type="number" min="0" step="any" wire:model="tara"></label>@else
                <div class="grid gap-3 sm:grid-cols-2"><label><span class="erp-label">Nomor polisi</span><input class="erp-input" wire:model="isi.polisi"></label><label><span class="erp-label">Pengemudi</span><input class="erp-input" wire:model="isi.sopir"></label></div>@endif
                <label class="block"><span class="erp-label">Produk</span><select class="erp-input" wire:model="isi.produk"><option value="">Pilih produk</option>@foreach ($produks as $id => $p)<option value="{{ $id }}">{{ $p }}</option>@endforeach</select></label>
                <div class="grid gap-3 sm:grid-cols-2"><label><span class="erp-label">Mitra</span><select class="erp-input" wire:model="isi.mitra"><option value="">Pilih mitra</option>@foreach ($mitras as $id => $p)<option value="{{ $id }}">{{ $p }}</option>@endforeach</select></label><label><span class="erp-label">Nomor dokumen</span><input class="erp-input" wire:model="isi.dokumen"></label></div>
                <label class="block"><span class="erp-label">Catatan</span><input class="erp-input" wire:model="isi.catatan"></label>
                <button type="button" class="erp-tombol utama" wire:click="simpan" wire:loading.attr="disabled">{{ $cara === 'barang' ? 'Simpan' : 'Simpan timbang pertama' }}</button>
            </div>
        </section>
        <div class="space-y-4">
            <section class="erp-bidang"><div class="erp-kepala"><h2>Menunggu timbang kedua</h2></div>
                @forelse ($menunggu as $w)<div class="erp-isi flex flex-wrap items-center justify-between gap-2 border-b border-[var(--erp-garis)] text-sm" wire:key="w{{ $w->id }}"><span><b class="font-semibold">{{ $w->vehicle_plate }}</b> {{ $w->product?->name }}<br><span class="erp-redup">{{ $w->gross_at->format('d/m H:i') }}, {{ $n($w->gross) }} kg</span></span><button type="button" class="erp-tombol" wire:click="kedua({{ $w->id }})">Pakai berat di atas</button></div>@empty<p class="erp-kosong">Tidak ada kendaraan yang menunggu.</p>@endforelse
            </section>
            <section class="erp-bidang"><div class="erp-kepala"><h2>Terakhir ditimbang</h2></div>
                @if ($terakhir->isEmpty())<p class="erp-kosong">Belum ada hasil timbang.</p>@else<div class="erp-gulung"><table class="erp-tabel"><thead><tr><th>Nomor</th><th>Barang</th><th class="kanan">Neto (kg)</th><th></th></tr></thead><tbody>@foreach ($terakhir as $w)<tr><td>{{ $w->number }}</td><td>{{ $w->product?->name }} {{ $w->vehicle_plate }}</td><td class="kanan">{{ $n($w->net) }}</td><td><a target="_blank" href="{{ route('cetak.timbang', $w) }}">Cetak</a></td></tr>@endforeach</tbody></table></div>@endif
            </section>
        </div>
    </div>
</x-filament-panels::page>
