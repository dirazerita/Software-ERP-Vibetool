@php
    use App\Support\Rp;
@endphp
<x-filament-panels::page>
    @if (! $shift)
        <section class="erp-bidang erp-isi mx-auto w-full max-w-md space-y-3">
            <h2 class="text-lg font-semibold">Buka shift</h2>
            <label class="block"><span class="erp-label">Mesin kasir</span><select class="erp-input" wire:model="register">@foreach ($mesin as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></label>
            <label class="block"><span class="erp-label">Uang tunai di laci (Rp)</span><input type="number" min="0" class="erp-input" wire:model="kasAwal"></label>
            <button type="button" class="erp-tombol utama w-full" wire:click="buka">Mulai berjualan</button>
            <p class="erp-kecil erp-redup">Internet sering putus? <a class="erp-tautan" href="{{ asset('kasir/index.html') }}" target="_blank" rel="noopener">Pakai kasir luring</a></p>
        </section>
    @else
        <div x-data="kasir(@js(['pelanggan' => $pelanggan, 'nilaiPoin' => $nilaiPoin, 'cara' => \App\Services\PosService::METHODS, 'strukUrl' => route('cetak.struk', ['id' => '__'])]))" x-on:keydown.f2.window.prevent="$refs.cari.focus()" x-on:keydown.f9.window.prevent="bukaBayar()">
            <div class="erp-kasir">
                <section class="erp-bidang">
                    <div class="erp-kepala">
                        <input x-ref="cari" class="erp-input flex-1" placeholder="Pindai kode batang atau ketik nama barang (F2)" aria-label="Cari barang" x-model="kata" x-on:input.debounce.250ms="muat()" x-on:keydown.enter.prevent="pindai()" autofocus>
                        <select class="erp-input !w-44" aria-label="Kategori" x-model="kategori" x-on:change="muat()"><option value="">Semua kategori</option>@foreach ($kategori as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
                    </div>
                    <div class="erp-barang">
                        <template x-for="b in barang" :key="b.id + '-' + b.satuan">
                            <button type="button" class="erp-fokus" x-on:click="tambah(b)"><span><img x-show="b.gambar" :src="b.gambar" alt=""><b class="font-semibold" x-text="b.nama"></b></span><span class="mt-1 flex items-end justify-between gap-1"><span x-text="rp(b.harga)"></span><span class="erp-kecil" :class="b.stok !== null && b.stok <= 0 ? 'erp-buruk' : 'erp-redup'" x-show="b.stok !== null" x-text="'stok ' + angka(b.stok)"></span></span></button>
                        </template>
                        <p class="erp-kosong col-span-full" x-show="! barang.length && ! memuat">Barang tidak ditemukan.</p>
                    </div>
                </section>
                <section class="erp-bidang">
                    <div class="erp-kepala"><select class="erp-input" aria-label="Pelanggan" x-model="mitra" x-on:change="poin = 0; hitung()"><option value="">Pelanggan umum</option><template x-for="p in o.pelanggan" :key="p.id"><option :value="p.id" x-text="p.name + (p.phone ? ' · ' + p.phone : '')"></option></template></select></div>
                    <div class="erp-keranjang">
                        <template x-for="(k, i) in keranjang" :key="k.kunci">
                            <div class="grid grid-cols-[1fr_auto] gap-x-2 border-b border-[var(--erp-garis)] px-4 py-2 text-sm">
                                <b class="font-semibold" x-text="k.nama"></b><b x-text="rp(k.jumlah ?? k.harga * k.qty)"></b>
                                <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                    <button type="button" class="erp-tombol !min-h-8 !px-2.5" x-on:click="ubah(i, k.qty - 1)" aria-label="Kurangi">-</button><input type="number" min="0" step="any" class="erp-input !min-h-8 !w-16 text-center" x-model.number="k.qty" x-on:change="ubah(i, k.qty)" :aria-label="'Jumlah ' + k.nama"><button type="button" class="erp-tombol !min-h-8 !px-2.5" x-on:click="ubah(i, k.qty + 1)" aria-label="Tambah">+</button>
                                    <span class="erp-redup erp-kecil" x-text="(k.nama_satuan || '') + ' x ' + rp(k.harga)"></span>
                                    <label class="erp-kecil flex items-center gap-1">Disk %<input type="number" min="0" max="100" class="erp-input !min-h-8 !w-14" x-model.number="k.disk" x-on:change="hitung()"></label>
                                    <input x-show="k.lacak !== 'tidak'" class="erp-input !min-h-8 !w-32" placeholder="Lot/seri" x-model="k.lot" aria-label="Lot atau seri">
                                </div>
                                <button type="button" class="erp-buruk erp-kecil self-end pb-2 font-semibold" x-on:click="keranjang.splice(i, 1); hitung()">Hapus</button>
                            </div>
                        </template>
                        <p class="erp-kosong" x-show="! keranjang.length">Keranjang kosong.</p>
                        <template x-for="g in (h?.gratis || [])"><p class="erp-baik px-4 py-2 text-sm" x-text="'Gratis: ' + g.nama + ' x ' + g.qty"></p></template>
                    </div>
                    <div class="border-t border-[var(--erp-garis)] p-4 text-sm">
                        <div class="mb-2 flex gap-2"><input class="erp-input" placeholder="Kode promo" aria-label="Kode promo" x-model="kode" x-on:change="hitung()"><input type="number" min="0" class="erp-input !w-28" placeholder="Poin" aria-label="Tukar poin" x-show="mitra && o.nilaiPoin > 0" x-model.number="poin" x-on:change="hitung()"></div>
                        <p class="erp-redup erp-kecil" x-show="mitra && h?.poin" x-text="'Poin pelanggan: ' + h?.poin"></p>
                        <div class="erp-total"><span class="erp-redup">Subtotal</span><span x-text="rp(h?.subtotal || 0)"></span></div>
                        <div class="erp-total erp-baik" x-show="h?.potongan"><span x-text="'Potongan' + (h?.promo?.length ? ' (' + h.promo.join(', ') + ')' : '')"></span><span x-text="'-' + rp(h?.potongan || 0)"></span></div>
                        <div class="erp-total" x-show="h?.pajak"><span class="erp-redup">Pajak</span><span x-text="rp(h?.pajak || 0)"></span></div>
                        <div class="erp-total besar my-1"><span>Total</span><span x-text="rp(h?.total || 0)"></span></div>
                        <div class="flex gap-2"><button type="button" class="erp-tombol" x-on:click="tahan()" x-text="keranjang.length || ! ditahan.length ? 'Tahan' : 'Ambil (' + ditahan.length + ')'"></button><button type="button" class="erp-tombol utama flex-1" x-on:click="bukaBayar()" :disabled="! keranjang.length || menghitung">Bayar (F9)</button></div>
                    </div>
                </section>
            </div>
            <div class="mt-3 flex flex-wrap items-center justify-between gap-2 text-sm"><span class="erp-redup">{{ $shift->posRegister?->name }}, dibuka {{ $shift->opened_at->format('d/m H:i') }}. {{ $ringkas['transaksi'] }} transaksi, {{ Rp::f($ringkas['total']) }}</span><button type="button" class="erp-tombol" x-on:click="tutup = true">Tutup shift</button></div>

            <template x-teleport="body"><div class="erp-latar" x-show="dialog" x-cloak x-on:keydown.escape.window="dialog = false"><div class="erp-bidang erp-dialog erp-isi space-y-3" role="dialog" aria-label="Pembayaran" x-trap="dialog">
                <div class="erp-total besar"><span>Tagihan</span><span x-text="rp(h?.total || 0)"></span></div>
                <template x-for="(b, i) in bayar" :key="i"><div class="grid grid-cols-[9rem_1fr_auto] gap-2"><select class="erp-input" x-model="b.cara" aria-label="Cara bayar"><template x-for="(n, k) in o.cara" :key="k"><option :value="k" x-text="n" :selected="k === b.cara"></option></template></select><input type="number" min="0" class="erp-input text-right" x-model.number="b.jumlah" x-show="b.cara !== 'tempo'" aria-label="Jumlah"><button type="button" class="erp-tombol" x-show="bayar.length > 1" x-on:click="bayar.splice(i, 1)" aria-label="Hapus cara bayar">x</button><input class="erp-input col-span-3" x-show="! ['tunai', 'tempo'].includes(b.cara)" x-model="b.ref" placeholder="Nomor referensi (opsional)" aria-label="Referensi"></div></template>
                <div class="flex flex-wrap gap-1.5"><template x-for="n in pecahan()" :key="n"><button type="button" class="erp-tombol" x-on:click="bayar[0].jumlah = n" x-text="rp(n)"></button></template><button type="button" class="erp-tombol" x-on:click="bayar.push({ cara: 'qris', jumlah: Math.max(0, h.total - diterima()), ref: '' })">+ Cara bayar lain</button></div>
                <input class="erp-input" x-model="catatan" placeholder="Catatan (opsional)" aria-label="Catatan">
                <div class="erp-total text-base font-semibold"><span x-text="diterima() >= h?.total ? 'Kembalian' : 'Kurang'"></span><span :class="diterima() >= h?.total ? 'erp-baik' : 'erp-buruk'" x-text="rp(Math.abs(diterima() - (h?.total || 0)))"></span></div>
                <div class="flex gap-2"><button type="button" class="erp-tombol" x-on:click="dialog = false">Batal</button><button type="button" class="erp-tombol utama flex-1" x-on:click="proses()" :disabled="sibuk" x-text="sibuk ? 'Menyimpan...' : 'Selesaikan'"></button></div>
            </div></div></template>
            <template x-teleport="body"><div class="erp-latar" x-show="struk" x-cloak><div class="erp-bidang erp-dialog erp-isi space-y-3 text-center" role="dialog" aria-label="Transaksi selesai">
                <p class="erp-redup" x-text="struk?.nomor"></p><p class="text-3xl font-bold" x-text="'Kembalian ' + rp(struk?.kembali || 0)"></p><p x-text="'Total ' + rp(struk?.total || 0)"></p>
                <div class="grid grid-cols-2 gap-2"><button type="button" class="erp-tombol" x-on:click="cetak()">Cetak struk</button><a class="erp-tombol" target="_blank" :href="'https://wa.me/?text=' + encodeURIComponent('Struk ' + struk?.nomor + ' ' + rp(struk?.total || 0) + ' ' + struk?.url)">Kirim WhatsApp</a></div>
                <button type="button" class="erp-tombol utama w-full" x-on:click="struk = null; $nextTick(() => $refs.cari.focus())">Transaksi baru</button>
            </div></div></template>
            <div class="erp-latar" x-show="tutup" x-cloak><div class="erp-bidang erp-dialog erp-isi space-y-3" role="dialog" aria-label="Tutup shift">
                <h2 class="text-lg font-semibold">Tutup shift</h2>
                <div class="text-sm">@foreach ($ringkas['cara'] as $c => $n)<div class="erp-total"><span>{{ \App\Services\PosService::METHODS[$c] ?? $c }}</span><span>{{ Rp::f($n) }}</span></div>@endforeach @if ($ringkas['bon'] > 0)<div class="erp-total"><span>Bon</span><span>{{ Rp::f($ringkas['bon']) }}</span></div>@endif<div class="erp-total font-semibold"><span>Seharusnya di laci</span><span>{{ Rp::f($ringkas['laci']) }}</span></div></div>
                <label class="block"><span class="erp-label">Uang tunai dihitung (Rp)</span><input type="number" min="0" class="erp-input" wire:model="kasAkhir"></label>
                <p class="erp-redup erp-kecil">Selisihnya dicatat sebagai jurnal pembulatan.</p>
                <div class="flex gap-2"><button type="button" class="erp-tombol" x-on:click="tutup = false">Batal</button><button type="button" class="erp-tombol utama flex-1" wire:click="tutup">Tutup shift</button></div>
            </div></div>
        </div>
    @endif
        @script
        <script>
            Alpine.data('kasir', (o) => ({
                o, kata: '', kategori: '', barang: [], memuat: false, keranjang: [], h: null, mitra: '', kode: '', poin: 0, dialog: false, bayar: [], catatan: '', sibuk: false, struk: null, tutup: false, menghitung: false, urut: 0,
                ditahan: JSON.parse(localStorage.getItem('erp-tahan') || '[]'),
                init() { this.muat(); },
                rp: (n) => 'Rp' + Math.round(n || 0).toLocaleString('id-ID'),
                angka: (n) => Number(n || 0).toLocaleString('id-ID'),
                async muat() { this.memuat = true; const r = await $wire.cari(this.kata, this.kategori ? Number(this.kategori) : null); this.barang = r.barang; this.memuat = false; return r; },
                async pindai() { if (! this.kata.trim()) return; const r = await this.muat(); if (r.persis || r.barang.length === 1) { this.tambah(r.barang[0]); this.kata = ''; this.muat(); } },
                tambah(b) { const ada = this.keranjang.find((k) => k.id === b.id && k.satuan === b.satuan && ! k.lot); ada ? ada.qty++ : this.keranjang.push({ ...b, qty: 1, disk: 0, lot: '', kunci: Date.now() + Math.random() }); this.hitung(); },
                ubah(i, q) { q > 0 ? this.keranjang[i].qty = q : this.keranjang.splice(i, 1); this.hitung(); },
                isi() { return this.keranjang.map((k) => ({ id: k.id, qty: k.qty, satuan: k.satuan, disk: k.disk || 0, lot: k.lot })); },
                async hitung() {
                    if (! this.keranjang.length) { this.h = null; return; }
                    const no = ++this.urut; this.menghitung = true;
                    const h = await $wire.hitung(this.isi(), this.kode || null, this.mitra ? Number(this.mitra) : null, Number(this.poin) || 0);
                    if (no !== this.urut) return;
                    this.menghitung = false;
                    if (! h) { this.poin = 0; return; }
                    this.h = h; h.baris.forEach((b, i) => { if (this.keranjang[i]) { this.keranjang[i].harga = b.harga; this.keranjang[i].jumlah = b.jumlah; } });
                },
                bukaBayar() { if (! this.keranjang.length || ! this.h || this.menghitung) return; this.bayar = [{ cara: 'tunai', jumlah: this.h.total, ref: '' }]; this.dialog = true; },
                diterima() { return this.bayar.reduce((a, b) => a + (b.cara === 'tempo' ? 0 : Number(b.jumlah) || 0), 0); },
                pecahan() { const t = this.h?.total || 0; return [...new Set([t, ...[10000, 20000, 50000, 100000].map((p) => Math.ceil(t / p) * p)])].slice(0, 5); },
                async proses() {
                    this.sibuk = true;
                    const s = await $wire.bayar(this.isi(), this.bayar, this.mitra ? Number(this.mitra) : null, this.kode || null, Number(this.poin) || 0, this.catatan);
                    this.sibuk = false;
                    if (! s) return;
                    this.struk = s; this.dialog = false; this.keranjang = []; this.h = null; this.mitra = ''; this.kode = ''; this.poin = 0; this.catatan = ''; this.muat();
                },
                cetak() { const f = document.createElement('iframe'); f.style.display = 'none'; f.src = o.strukUrl.replace('__', this.struk.id); f.onload = () => { f.contentWindow.print(); setTimeout(() => f.remove(), 60000); }; document.body.append(f); },
                tahan() { if (this.keranjang.length) { this.ditahan.push({ keranjang: this.keranjang, mitra: this.mitra }); this.keranjang = []; this.h = null; this.mitra = ''; } else if (this.ditahan.length) { const t = this.ditahan.shift(); this.keranjang = t.keranjang; this.mitra = t.mitra; this.hitung(); } localStorage.setItem('erp-tahan', JSON.stringify(this.ditahan)); },
            }));
        </script>
        @endscript
</x-filament-panels::page>
