@extends('publik.dasar')
@php
    use App\Support\Rp;
    use App\Services\RestaurantService as R;
@endphp
@section('judul', 'Meja '.$meja->code)
@section('isi')
<div class="pub-baris"><h1>Meja {{ $meja->code }}</h1>@if ($buka)<div class="pub-baris">@foreach (['pelayan' => 'Panggil pelayan', 'tagihan' => 'Minta tagihan'] as $k => $l)<form method="post" action="{{ route('meja.panggil', $meja->token) }}">@csrf<input type="hidden" name="untuk" value="{{ $k }}"><button class="erp-tombol">{{ $l }}</button></form>@endforeach</div>@endif</div>
@if ($pesanan && $pesanan->items->where('status', '!=', 'batal')->isNotEmpty())
<section class="erp-bidang"><div class="erp-kepala"><h2>Pesanan meja ini</h2></div><div class="erp-gulung"><table class="erp-tabel"><tbody>@foreach ($pesanan->items->where('status', '!=', 'batal') as $i)<tr><td>{{ Rp::n($i->qty) }} {{ $i->name }}</td><td><span class="erp-lencana {{ in_array($i->status, ['siap', 'diantar'], true) ? 'baik' : '' }}">{{ $i->status === 'draf' ? 'Dicatat kasir' : R::STEPS[$i->status] }}</span></td><td class="kanan">{{ Rp::f($i->price * $i->qty) }}</td></tr>@endforeach</tbody></table></div><p class="erp-isi erp-kecil erp-redup">Pajak dan biaya pelayanan, bila ada, dihitung saat pembayaran.</p></section>
@endif
@if (! $buka)<p class="erp-bidang erp-kosong">Pemesanan dari meja sedang tutup. Panggil pelayan kami.</p>@else
@foreach ($menu as $kategori => $daftar)<section><h2>{{ $kategori }}</h2><div class="pub-etalase" style="margin-top:.5rem">@foreach ($daftar as $b)<article class="erp-bidang">@if ($b->image)<div class="gambar"><img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($b->image) }}" alt="{{ $b->name }}" loading="lazy"></div>@endif<h3 style="font-size:.9375rem;line-height:1.35">{{ $b->name }}</h3>@if ($b->description)<p class="erp-kecil erp-redup">{{ \Illuminate\Support\Str::limit(strip_tags($b->description), 90) }}</p>@endif<b>{{ Rp::f($b->sale_price) }}</b><button type="button" class="erp-tombol utama" style="margin-top:auto" data-menu="{{ $b->id }}" @disabled($data[$b->id]['habis'])>{{ $data[$b->id]['habis'] ? 'Habis' : 'Pilih' }}</button></article>@endforeach</div></section>@endforeach
<dialog id="pilih" class="erp-bidang" style="width:min(28rem,92vw);margin:auto;color:inherit"><form method="dialog" class="erp-isi pub-bentuk"><h2 data-nama></h2><div data-kelompok class="pub-bentuk"></div><label><span class="erp-label">Jumlah</span><input type="number" min="1" max="50" value="1" class="erp-input" data-jumlah></label><label><span class="erp-label">Catatan untuk dapur</span><input class="erp-input" maxlength="200" data-catatan></label><p class="erp-buruk erp-kecil" data-galat role="alert"></p><div class="pub-baris"><button class="erp-tombol" value="batal">Batal</button><button type="button" class="erp-tombol utama" data-tambah>Tambah</button></div></form></dialog>
<form method="post" action="{{ route('meja', $meja->token) }}" class="erp-bidang erp-isi pub-bentuk" id="kirim" hidden style="position:sticky;bottom:.75rem">@csrf<h2>Akan dipesan</h2><ul data-isi style="display:grid;gap:.375rem;padding:0;list-style:none"></ul><label><span class="erp-label">Nama Anda (opsional)</span><input class="erp-input" name="nama" maxlength="60"></label><input type="hidden" name="isi"><button class="erp-tombol utama">Pesan sekarang</button></form>
<script>
(() => {
    const menu = @js($data), kata = @js(\App\Support\Kamus::daftar(['hapus' => 'Hapus', 'pilih' => 'Pilih dulu', 'wajib' => 'Wajib'])), rp = (n) => 'Rp' + Math.round(n).toLocaleString('id-ID');
    const $ = (s, r = document) => r.querySelector(s), kotak = $('#pilih'), form = $('#kirim');
    let isi = [], kini = null;
    const el = (tag, isi, sifat = {}) => { const e = Object.assign(document.createElement(tag), sifat); e.append(...[].concat(isi)); return e; };
    const gambar = () => {
        form.hidden = ! isi.length;
        $('[name=isi]', form).value = JSON.stringify(isi.map(({ id, qty, pilihan, catatan }) => ({ id, qty, pilihan, catatan })));
        $('[data-isi]', form).replaceChildren(...isi.map((b, i) => { const li = el('li', [el('span', b.qty + ' ' + b.nama), el('span', [rp(b.harga * b.qty) + ' ', el('button', kata.hapus, { type: 'button', className: 'erp-buruk', onclick: () => { isi.splice(i, 1); gambar(); } })])]); li.className = 'pub-baris'; return li; }));
    };
    document.querySelectorAll('[data-menu]').forEach((t) => t.addEventListener('click', () => {
        kini = +t.dataset.menu; const m = menu[kini];
        $('[data-nama]', kotak).textContent = m.nama; $('[data-jumlah]', kotak).value = 1; $('[data-catatan]', kotak).value = ''; $('[data-galat]', kotak).textContent = '';
        $('[data-kelompok]', kotak).replaceChildren(...m.kelompok.map((g) => el('fieldset', [el('legend', g.nama + (g.min ? ' (' + kata.wajib + ')' : '')), ...g.pilihan.map((p) => el('label', [el('input', [], { type: g.maks > 1 ? 'checkbox' : 'radio', name: 'g' + g.id, value: p.nama }), ' ' + p.nama + (p.harga > 0 ? ' +' + rp(p.harga) : '')], { style: 'display:block;padding:.25rem 0' }))], { style: 'border:0;padding:0' })));
        kotak.showModal();
    }));
    $('[data-tambah]', kotak).addEventListener('click', () => {
        const m = menu[kini], pilihan = {}; let harga = m.harga, teks = [];
        for (const g of m.kelompok) {
            const v = [...kotak.querySelectorAll('[name=g' + g.id + ']:checked')].map((x) => x.value);
            if (v.length < g.min || v.length > g.maks) { $('[data-galat]', kotak).textContent = kata.pilih + ': ' + g.nama; return; }
            if (v.length) { pilihan[g.id] = v; teks.push(...v); harga += g.pilihan.filter((p) => v.includes(p.nama)).reduce((a, p) => a + (+p.harga || 0), 0); }
        }
        isi.push({ id: kini, qty: Math.max(1, Math.min(50, +$('[data-jumlah]', kotak).value || 1)), pilihan, catatan: $('[data-catatan]', kotak).value.trim(), nama: m.nama + (teks.length ? ' (' + teks.join(', ') + ')' : ''), harga });
        gambar(); kotak.close();
    });
})();
</script>
@endif
@endsection
