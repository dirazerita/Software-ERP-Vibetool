@php
    use App\Support\Rp;
    use App\Services\RestaurantService as R;
@endphp
<x-filament-panels::page>
@if (! $pesan)
    <div class="space-y-4" wire:poll.15s>
        @unless ($shift)<p class="erp-bidang erp-isi text-sm">Belum ada shift yang terbuka. Pesanan bisa dicatat, tetapi pembayaran perlu shift. <a class="erp-tautan" href="{{ \App\Filament\Pages\Pos\Kasir::getUrl() }}">Buka shift</a></p>@endunless
        <div class="flex flex-wrap gap-2"><button type="button" class="erp-tombol" wire:click="bukaLain('bungkus')">Pesanan bungkus</button><button type="button" class="erp-tombol" wire:click="bukaLain('antar')">Pesanan antar</button>
            @foreach ($lain as $o)<button type="button" class="erp-tombol" wire:key="l{{ $o->id }}" wire:click="$set('pesanan', {{ $o->id }})">{{ R::KINDS[$o->kind] }} {{ $o->number }}</button>@endforeach
        </div>
        @forelse ($meja as $area => $daftar)
            <section><h2 class="mb-2 font-semibold">{{ $area }}</h2><div class="erp-meja">
                @foreach ($daftar as $m)
                    @php
                        $o = $jalan[$m->id] ?? null;
                        $tunggu = $o?->items->where('status', 'menunggu')->count();
                        $siap = $o?->items->where('status', 'siap')->count();
                        $panggil = R::calls($m);
                        $pesanMeja = $booking[$m->id][0] ?? null;
                    @endphp
                    <button type="button" class="{{ $o ? 'isi' : '' }} {{ $panggil || $tunggu ? 'penting' : '' }}" wire:key="m{{ $m->id }}" wire:click="bukaMeja({{ $m->id }})">
                        <b>{{ $m->code }}</b>
                        <span class="erp-kecil">@if ($o){{ $o->customer_name ?: $o->guests.' tamu' }}, {{ $o->opened_at->format('H:i') }}@else{{ $m->seats }} kursi @endif</span>
                        @if ($o)<span class="font-semibold">{{ Rp::f($o->items->where('status', '!=', 'batal')->sum(fn ($i) => ($i->qty - $i->qty_paid) * $i->price)) }}</span>@endif
                        @if ($panggil)<span class="erp-lencana buruk">{{ $panggil['untuk'] === 'tagihan' ? 'Minta tagihan' : 'Panggil pelayan' }}</span>@endif
                        @if ($tunggu)<span class="erp-lencana awas">{{ $tunggu }} pesanan QR</span>@endif
                        @if ($siap)<span class="erp-lencana baik">{{ $siap }} siap antar</span>@endif
                        @if (! $o && $pesanMeja)<span class="erp-lencana">Dipesan {{ mb_substr($pesanMeja->time, 0, 5) }}</span>@endif
                    </button>
                @endforeach
            </div></section>
        @empty
            <p class="erp-bidang erp-kosong">Belum ada meja. <a class="erp-tautan" href="{{ \App\Filament\Resources\Pos\DiningTableResource::getUrl() }}">Tambah meja</a></p>
        @endforelse
    </div>
@else
    <div class="erp-kasir" wire:poll.20s>
        <section class="erp-bidang">
            <div class="erp-kepala"><button type="button" class="erp-tombol" wire:click="tutup">Semua meja</button><input class="erp-input flex-1" placeholder="Cari menu" aria-label="Cari menu" wire:model.live.debounce.300ms="kata"><select class="erp-input !w-44" aria-label="Kategori" wire:model.live="kategori"><option value="">Semua kategori</option>@foreach ($kategoris as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></div>
            <div class="erp-barang">
                @forelse ($barang as $b)<button type="button" class="erp-fokus" wire:key="b{{ $b->id }}" wire:click="pilihMenu({{ $b->id }})"><span>@if ($b->image)<img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($b->image) }}" alt="">@endif<b class="font-semibold">{{ $b->name }}</b></span><span class="mt-1">{{ Rp::f($b->sale_price) }}</span></button>@empty<p class="erp-kosong col-span-full">Menu tidak ditemukan.</p>@endforelse
            </div>
        </section>
        <section class="erp-bidang">
            <div class="erp-kepala"><div><h2>{{ $pesan->diningTable ? 'Meja '.$pesan->diningTable->code : R::KINDS[$pesan->kind] }}</h2><p class="erp-kecil erp-redup">{{ $pesan->number }}{{ $pesan->customer_name ? ', '.$pesan->customer_name : '' }}</p></div><a class="erp-tautan erp-kecil" target="_blank" href="{{ route('cetak.dapur', $pesan) }}">Cetak tiket dapur</a></div>
            <div class="erp-keranjang">
                @forelse ($isi as $i)
                    <div class="border-b border-[var(--erp-garis)] px-4 py-2 text-sm" wire:key="i{{ $i->id }}-{{ $i->status }}">
                        <div class="flex justify-between gap-2"><b class="font-semibold">{{ Rp::n($i->qty) }} {{ $i->name }}</b><b>{{ Rp::n($i->price * $i->qty) }}</b></div>
                        <div class="mt-1 flex flex-wrap items-center gap-2">
                            <span class="erp-lencana {{ ['draf' => 'awas', 'menunggu' => 'awas', 'siap' => 'baik', 'diantar' => 'baik'][$i->status] ?? '' }}">{{ $i->qty_paid >= $i->qty ? 'Lunas' : R::STEPS[$i->status] }}</span>
                            @if ($i->status === 'draf')<button type="button" class="erp-tombol !min-h-8 !px-2.5" wire:click="ubahJumlah({{ $i->id }}, -1)" aria-label="Kurangi">-</button><button type="button" class="erp-tombol !min-h-8 !px-2.5" wire:click="ubahJumlah({{ $i->id }}, 1)" aria-label="Tambah">+</button><input class="erp-input !min-h-8 !w-36" placeholder="Catatan" aria-label="Catatan menu" value="{{ $i->note }}" x-on:change="$wire.catat({{ $i->id }}, $el.value)">@elseif ($i->note)<span class="erp-redup erp-kecil">{{ $i->note }}</span>@endif
                            @if ($i->status === 'draf')<button type="button" class="erp-buruk erp-kecil ml-auto font-semibold" wire:click="hapus({{ $i->id }})">Hapus</button>@elseif ($i->qty_paid <= 0)<button type="button" class="erp-buruk erp-kecil ml-auto font-semibold" wire:click="hapus({{ $i->id }})" wire:confirm="Batalkan menu ini?">Batalkan</button>@endif
                        </div>
                    </div>
                @empty<p class="erp-kosong">Pilih menu di sebelah kiri.</p>@endforelse
            </div>
            <div class="space-y-3 border-t border-[var(--erp-garis)] p-4 text-sm">
                <div><div class="erp-total"><span class="erp-redup">Subtotal</span><span>{{ Rp::f($tagihan['subtotal']) }}</span></div>@if ($tagihan['potongan'])<div class="erp-total erp-baik"><span>Potongan</span><span>-{{ Rp::f($tagihan['potongan']) }}</span></div>@endif @if ($tagihan['pajak'])<div class="erp-total"><span class="erp-redup">Pajak</span><span>{{ Rp::f($tagihan['pajak']) }}</span></div>@endif<div class="erp-total besar"><span>Total</span><span>{{ Rp::f($tagihan['total']) }}</span></div></div>
                <div class="flex gap-2"><button type="button" class="erp-tombol flex-1" wire:click="kirim" @disabled(! $isi->whereIn('status', ['draf', 'menunggu'])->count())>Kirim ke dapur</button><button type="button" class="erp-tombol utama flex-1" wire:click="bukaKasir" @disabled(! $tagihan['total'])>Bayar</button></div>
                <div class="flex gap-2"><select class="erp-input" aria-label="Pindah atau gabung meja" wire:model="pindah"><option value="">Pindah atau gabung ke meja</option>@foreach ($mejas as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select><button type="button" class="erp-tombol" wire:click="pindahkan">Pindah</button><button type="button" class="erp-tombol bahaya" wire:click="batal" wire:confirm="Batalkan seluruh pesanan ini?">Batal</button></div>
            </div>
        </section>
    </div>
    @if ($dipilih)
        <div class="erp-latar"><form class="erp-bidang erp-dialog erp-isi space-y-3" role="dialog" aria-label="Pilihan menu" wire:submit="tambah">
            <h2 class="text-lg font-semibold">{{ $dipilih->name }}</h2>
            @foreach (R::groups($dipilih) as $g)<fieldset><legend class="erp-label">{{ $g->name }}{{ $g->min_pick ? ' (wajib)' : '' }}</legend><div class="flex flex-wrap gap-2">@foreach ($g->options ?? [] as $o)<label class="erp-tombol">@if ($g->max_pick > 1)<input type="checkbox" wire:model="pilih.{{ $g->id }}.{{ $o['nama'] }}">@else<input type="radio" wire:model="pilih.{{ $g->id }}" value="{{ $o['nama'] }}" name="g{{ $g->id }}">@endif {{ $o['nama'] }}@if (! empty($o['harga'])) <span class="erp-redup">+{{ Rp::n($o['harga']) }}</span>@endif</label>@endforeach</div></fieldset>@endforeach
            <label class="block"><span class="erp-label">Jumlah</span><input type="number" min="1" step="any" class="erp-input" wire:model="jumlah"></label>
            <label class="block"><span class="erp-label">Catatan untuk dapur</span><input class="erp-input" maxlength="200" wire:model="catatan"></label>
            <div class="flex gap-2"><button type="button" class="erp-tombol" wire:click="$set('menuId', null)">Batal</button><button class="erp-tombol utama flex-1">Tambah</button></div>
        </form></div>
    @endif
    @if ($kasir)
        <div class="erp-latar"><form class="erp-bidang erp-dialog erp-isi space-y-3" role="dialog" aria-label="Pembayaran" wire:submit="bayar">
            <div class="erp-total besar"><span>Tagihan</span><span>{{ Rp::f($tagihan['total']) }}</span></div>
            <details><summary class="erp-tautan erp-kecil cursor-pointer">Bayar terpisah</summary><p class="erp-kecil erp-redup my-2">Isi jumlah yang dibayar sekarang. Kosongkan semua untuk membayar seluruhnya.</p>@foreach ($isi->filter(fn ($i) => $i->qty_paid < $i->qty) as $i)<label class="mb-1 flex items-center justify-between gap-2 text-sm"><span>{{ $i->name }} (sisa {{ Rp::n($i->qty - $i->qty_paid) }})</span><input type="number" min="0" max="{{ $i->qty - $i->qty_paid }}" step="any" class="erp-input !w-24" wire:model.live.debounce.400ms="bagian.{{ $i->id }}"></label>@endforeach</details>
            <label class="block"><span class="erp-label">Cara bayar</span><select class="erp-input" wire:model.live="cara">@foreach (collect(\App\Services\PosService::METHODS)->except('tempo') as $k => $n)<option value="{{ $k }}">{{ $n }}</option>@endforeach</select></label>
            @if ($cara === 'tunai')<label class="block"><span class="erp-label">Uang diterima (Rp)</span><input type="number" min="0" class="erp-input" wire:model="uang" placeholder="{{ Rp::n($tagihan['total']) }}"></label>@endif
            <div class="flex gap-2"><button type="button" class="erp-tombol" wire:click="$set('kasir', false)">Batal</button><button class="erp-tombol utama flex-1">Selesaikan</button></div>
        </form></div>
    @endif
@endif
@if ($struk)
    <div class="erp-latar"><div class="erp-bidang erp-dialog erp-isi space-y-3 text-center" role="dialog" aria-label="Transaksi selesai"><p class="erp-redup">{{ $struk['nomor'] }}</p><p class="text-3xl font-bold">Kembalian {{ Rp::f($struk['kembali']) }}</p><p>Total {{ Rp::f($struk['total']) }}</p><a class="erp-tombol w-full" target="_blank" href="{{ route('cetak.struk', $struk['id']) }}">Cetak struk</a><button type="button" class="erp-tombol utama w-full" wire:click="selesai">Selesai</button></div></div>
@endif
</x-filament-panels::page>
