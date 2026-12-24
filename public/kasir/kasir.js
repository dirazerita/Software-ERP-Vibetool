// Kasir yang tetap berjualan tanpa internet. Penjualan disimpan di perangkat, lalu dikirim saat tersambung.
// Nomor "ref" dibuat sekali per penjualan, sehingga kiriman ulang tidak pernah menjadi transaksi kedua.
(() => {
    'use strict';
    const API = new URL('../api/v1/ponsel/', location.href).href;
    const $ = (s) => document.querySelector(s);
    const rp = (n) => 'Rp ' + Math.round(n || 0).toLocaleString('id-ID');
    const bulat = (n) => Math.round((n + Number.EPSILON) * 100) / 100;
    const esc = (t) => String(t ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
    const uuid = () => crypto.randomUUID ? crypto.randomUUID() : [...crypto.getRandomValues(new Uint8Array(16))].map((b) => b.toString(16).padStart(2, '0')).join('');

    // ---- Simpanan perangkat ----
    let db;
    const janji = (r) => new Promise((ok, no) => { r.onsuccess = () => ok(r.result); r.onerror = () => no(r.error); });
    const bukaDb = () => new Promise((ok, no) => {
        const r = indexedDB.open('kasir', 1);
        r.onupgradeneeded = () => { r.result.createObjectStore('isi'); r.result.createObjectStore('jual', { keyPath: 'ref' }); };
        r.onsuccess = () => ok(r.result); r.onerror = () => no(r.error);
    });
    const toko = (n, m = 'readonly') => db.transaction(n, m).objectStore(n);
    const ambil = (k) => janji(toko('isi').get(k));
    const simpan = (k, v) => janji(toko('isi', 'readwrite').put(v, k));
    const antre = () => janji(toko('jual').getAll());

    // ---- Keadaan ----
    const s = { akun: null, data: null, katalog: [], keranjang: [], mitra: '', kata: '', antre: [], tersambung: navigator.onLine, kirim: false };

    class Galat extends Error { constructor(pesan, kode, isi) { super(pesan); this.kode = kode; this.isi = isi; } }
    async function api(jalur, isi, cara) {
        let r;
        const batas = new AbortController();
        const jam = setTimeout(() => batas.abort(), 20000);
        try {
            r = await fetch(API + jalur, { method: cara ?? (isi ? 'POST' : 'GET'), signal: batas.signal, headers: { Accept: 'application/json', 'Accept-Language': window.kasirBahasa ?? 'id', ...(isi ? { 'Content-Type': 'application/json' } : {}), ...(s.akun ? { Authorization: 'Bearer ' + s.akun.token } : {}) }, body: isi ? JSON.stringify(isi) : undefined });
        } catch { jaringan(false); throw new Galat('Tidak tersambung ke server.', 0); } finally { clearTimeout(jam); }
        if (r.status >= 500) { jaringan(false); throw new Galat('Server sedang bermasalah.', 0); }
        jaringan(true);
        const j = await r.json().catch(() => ({}));
        if (r.status === 401 && s.akun) { s.akun = null; await simpan('akun', null); gambar(); }
        if (! r.ok) throw new Galat(j.pesan || j.message || 'Permintaan ditolak.', r.status, j);
        return j;
    }
    function jaringan(ya) { s.tersambung = ya; tanda(); }
    function tanda() {
        const n = s.antre.filter((a) => ! a.terkirim).length;
        $('#jaringan').innerHTML = `<span class="${s.tersambung ? 'baik' : 'buruk'}">${s.tersambung ? 'Tersambung' : 'Luring'}</span>${n ? ` <button type="button" id="lihatAntre" class="kecil">${n} belum terkirim</button>` : ''}`;
        $('#lihatAntre')?.addEventListener('click', daftarAntre);
    }

    // ---- Unduh data dan kirim penjualan ----
    async function segarkan() {
        const { data } = await api('kasir');
        const semua = [];
        for (let h = 1, n = 1; h <= n; h++) { const r = await api('kasir/katalog?halaman=' + h); semua.push(...r.data); n = r.jumlah_halaman; }
        s.data = data; s.katalog = semua;
        await simpan('data', data); await simpan('katalog', semua);
    }
    async function kirimAntrean() {
        if (s.kirim || ! s.akun) return;
        s.kirim = true;
        try {
            for (const j of (await antre()).filter((a) => ! a.terkirim).sort((a, b) => a.isi.waktu < b.isi.waktu ? -1 : 1)) {
                try {
                    const { data } = await api('kasir/jual', j.isi);
                    await janji(toko('jual', 'readwrite').put({ ...j, terkirim: true, nomor: data.nomor, galat: null }));
                } catch (e) {
                    if (e.kode === 0 || e.kode === 401) break;
                    await janji(toko('jual', 'readwrite').put({ ...j, galat: e.message }));
                }
            }
            // Struk yang sudah terkirim disimpan sebulan untuk dicetak ulang.
            const lama = new Date(Date.now() - 30 * 864e5).toISOString();
            for (const j of await antre()) if (j.terkirim && j.isi.waktu < lama) await janji(toko('jual', 'readwrite').delete(j.ref));
        } finally { s.kirim = false; s.antre = await antre(); tanda(); }
    }

    // ---- Hitungan, sama dengan server ----
    function hitung() {
        const termasuk = s.data?.harga_termasuk_pajak;
        let subtotal = 0, pajak = 0, bersih = 0;
        for (const k of s.keranjang) {
            const kotor = bulat(k.qty * k.harga * (1 - (k.disk || 0) / 100));
            const p = termasuk && k.pajak ? bulat(kotor - kotor / (1 + k.pajak)) : bulat(kotor * k.pajak);
            subtotal += kotor; pajak += p; bersih += termasuk ? kotor - p : kotor;
        }
        return { subtotal, pajak, total: Math.round(bulat(bersih + pajak)) };
    }
    function tambah(p, sat) {
        const u = sat ?? p;
        const ada = s.keranjang.find((k) => k.id === p.id && k.satuan === u.satuan);
        if (ada) ada.qty++; else s.keranjang.push({ id: p.id, nama: p.nama, satuan: u.satuan, nama_satuan: u.nama_satuan, harga: u.harga, pajak: p.pajak, qty: 1, disk: 0, lacak: p.lacak, lot: '' });
        gambarKeranjang();
    }
    function cari(kata) {
        const k = kata.trim().toLowerCase();
        if (! k) return s.katalog.slice(0, 60);
        return s.katalog.filter((p) => p.nama.toLowerCase().includes(k) || p.sku.toLowerCase().includes(k) || p.kode === kata.trim()).slice(0, 60);
    }
    function pindai(kata) {
        const k = kata.trim();
        if (! k) return false;
        for (const p of s.katalog) {
            if (p.kode === k || p.sku.toLowerCase() === k.toLowerCase()) { tambah(p); return true; }
            const u = p.lain.find((u) => u.kode && u.kode === k);
            if (u) { tambah(p, u); return true; }
        }
        return false;
    }

    // ---- Tampilan ----
    const isi = $('#isi'), dialog = $('#dialog');
    const pesan = (e, tempat) => { const p = tempat.querySelector('.galat'); if (p) p.textContent = e?.message ?? e ?? ''; };
    function gambar() {
        $('#toko').textContent = s.data?.toko?.nama ?? 'Kasir';
        tanda();
        if (! s.akun) return layarMasuk();
        if (! s.data) return layarSiap();
        if (! s.data.shift) return layarBuka();
        layarJual();
    }
    function layarMasuk(kode = false, lama = {}) {
        isi.innerHTML = `<form class="bidang sempit"><h1>Masuk ke kasir</h1><label>Email<input name="email" type="email" autocomplete="username" required value="${esc(lama.email)}"></label><label>Kata sandi<input name="sandi" type="password" autocomplete="current-password" required value="${esc(lama.sandi)}"></label>${kode ? '<label>Kode autentikator<input name="kode" inputmode="numeric" autocomplete="one-time-code" required></label>' : ''}<p class="galat buruk kecil" role="alert"></p><button class="utama">Masuk</button><p class="redup kecil">Masuk pertama kali perlu internet. Setelah itu kasir tetap bisa dipakai tanpa internet.</p></form>`;
        isi.querySelector('form').onsubmit = async (e) => {
            e.preventDefault();
            const f = Object.fromEntries(new FormData(e.target));
            const b = e.target.querySelector('button'); b.disabled = true;
            try {
                const { data } = await api('masuk', { ...f, perangkat: 'Kasir luring' });
                s.akun = data; await simpan('akun', data);
                gambar(); await segarkan(); gambar(); kirimAntrean();
            } catch (g) { if (g.isi?.butuh_kode && ! kode) layarMasuk(true, f); else { b.disabled = false; pesan(g, isi); } }
        };
    }
    function layarSiap() {
        isi.innerHTML = '<div class="bidang sempit"><h1>Menyiapkan kasir</h1><p class="redup">Barang dan harga sedang disimpan ke perangkat ini.</p><p class="galat buruk kecil" role="alert"></p><button type="button">Coba lagi</button></div>';
        isi.querySelector('button').onclick = () => segarkan().then(gambar).catch((e) => pesan(e, isi));
    }
    function layarBuka() {
        isi.innerHTML = `<form class="bidang sempit"><h1>Buka shift</h1><label>Mesin kasir<select name="mesin">${s.data.mesin.map((m) => `<option value="${m.id}">${esc(m.name)}</option>`).join('')}</select></label><label>Uang tunai di laci (Rp)<input name="kas" type="number" min="0" value="0" required></label><p class="galat buruk kecil" role="alert"></p><button class="utama">Mulai berjualan</button><p class="redup kecil">Membuka dan menutup shift perlu internet.</p></form>`;
        isi.querySelector('form').onsubmit = async (e) => {
            e.preventDefault();
            const f = new FormData(e.target);
            try { s.data.shift = (await api('kasir/buka', { mesin: +f.get('mesin'), kas: +f.get('kas') })).data; await simpan('data', s.data); gambar(); kirimAntrean(); } catch (g) { pesan(g, isi); }
        };
    }
    function layarJual() {
        isi.innerHTML = `<div class="kerja"><section class="bidang"><input id="cari" type="search" placeholder="Pindai kode batang atau ketik nama barang" aria-label="Cari barang" autocomplete="off"><div class="barang" id="barang"></div></section>
            <section class="bidang"><select id="mitra" aria-label="Pelanggan"><option value="">Pelanggan umum</option>${s.data.pelanggan.map((p) => `<option value="${p.id}">${esc(p.name)}</option>`).join('')}</select><div id="keranjang"></div></section></div>
            <p class="baris kecil redup" style="margin-top:1rem;flex-wrap:wrap"><span>${esc(s.data.shift.mesin)}, dibuka ${esc(s.data.shift.dibuka)}</span><span class="cepat"><button type="button" id="segar">Perbarui harga</button><button type="button" id="tutup">Tutup shift</button><button type="button" id="keluar">Keluar</button></span></p>`;
        const c = $('#cari');
        const muat = () => {
            const b = cari(c.value);
            $('#barang').innerHTML = b.map((p, i) => `<button type="button" data-i="${i}"><b>${esc(p.nama)}</b><span class="baris"><span>${rp(p.harga)}</span><small>${p.stok === null ? '' : 'stok ' + p.stok.toLocaleString('id-ID')}</small></span></button>`).join('') || '<p class="redup">Barang tidak ditemukan.</p>';
            $('#barang').querySelectorAll('button').forEach((x) => x.onclick = () => tambah(b[+x.dataset.i]));
        };
        c.oninput = muat;
        c.onkeydown = (e) => { if (e.key === 'Enter') { e.preventDefault(); if (pindai(c.value)) { c.value = ''; muat(); } } };
        $('#mitra').value = s.mitra; $('#mitra').onchange = (e) => s.mitra = e.target.value;
        $('#segar').onclick = async (e) => { e.target.disabled = true; try { await segarkan(); gambar(); } catch (g) { tampil(`<p class="buruk">${esc(g.message)}</p>`); e.target.disabled = false; } };
        $('#tutup').onclick = tutupShift; $('#keluar').onclick = keluar;
        muat(); gambarKeranjang();
    }
    function gambarKeranjang() {
        const h = hitung();
        $('#keranjang').innerHTML = s.keranjang.map((k, i) => `<div class="item"><div class="baris"><b>${esc(k.nama)}</b><b>${rp(k.qty * k.harga * (1 - k.disk / 100))}</b></div><div class="baris"><span class="cepat"><button type="button" data-k="${i}" data-n="-1" aria-label="Kurangi ${esc(k.nama)}">-</button><input type="number" min="0" step="any" value="${k.qty}" data-q="${i}" aria-label="Jumlah ${esc(k.nama)}"><button type="button" data-k="${i}" data-n="1" aria-label="Tambah ${esc(k.nama)}">+</button></span><label class="cepat kecil" style="align-items:center">Diskon %<input type="number" min="0" max="${s.data.diskon_maks}" value="${k.disk}" data-d="${i}"></label></div>${k.lacak && k.lacak !== 'tidak' ? `<input placeholder="Nomor lot atau seri" value="${esc(k.lot)}" data-l="${i}" style="width:100%;margin-top:.4rem;text-align:left" aria-label="Lot atau seri ${esc(k.nama)}">` : ''}</div>`).join('') + (s.keranjang.length ? `<div class="baris kecil" style="margin-top:.7rem"><span class="redup">Subtotal</span><span>${rp(h.subtotal)}</span></div><div class="baris kecil"><span class="redup">Pajak</span><span>${rp(h.pajak)}</span></div><div class="baris total"><span>Total</span><span id="total">${rp(h.total)}</span></div><button type="button" class="utama" id="bayar" style="width:100%">Bayar</button>` : '<p class="redup">Keranjang kosong.</p>');
        const q = (sel, cara) => $('#keranjang').querySelectorAll(sel).forEach(cara);
        const ubah = (i, n) => { if (! (n > 0)) s.keranjang.splice(i, 1); else s.keranjang[i].qty = n; gambarKeranjang(); };
        q('[data-k]', (b) => b.onclick = () => ubah(+b.dataset.k, s.keranjang[+b.dataset.k].qty + +b.dataset.n));
        q('[data-q]', (x) => x.onchange = () => ubah(+x.dataset.q, +x.value));
        q('[data-d]', (x) => x.onchange = () => { s.keranjang[+x.dataset.d].disk = Math.min(s.data.diskon_maks, Math.max(0, +x.value || 0)); gambarKeranjang(); });
        q('[data-l]', (x) => x.onchange = () => s.keranjang[+x.dataset.l].lot = x.value);
        const b = $('#bayar'); if (b) b.onclick = layarBayar;
    }
    function tampil(html) {
        dialog.innerHTML = html + '<p><button type="button" class="tutup" style="width:100%">Tutup</button></p>';
        dialog.querySelector('.tutup').onclick = () => dialog.close();
        if (! dialog.open) dialog.showModal();
    }
    function keranjangKirim() { return s.keranjang.map((k) => ({ id: k.id, qty: k.qty, satuan: k.satuan, disk: k.disk || 0, harga: k.harga, lot: k.lot || null })); }
    async function layarBayar() {
        const h = hitung();
        let promo = [];
        // Bila tersambung, promo dan harga khusus pelanggan dihitung server lebih dulu.
        if (s.tersambung) try { const { data } = await api('kasir/hitung', { baris: keranjangKirim(), pelanggan: s.mitra ? +s.mitra : null }); Object.assign(h, { total: data.total }); promo = data.promo; } catch (g) { if (g.kode !== 0) return tampil(`<p class="buruk">${esc(g.message)}</p>`); }
        const daring = s.tersambung, ref = uuid();
        const cepat = [...new Set([h.total, ...[10000, 20000, 50000, 100000].map((x) => Math.ceil(h.total / x) * x)])].slice(0, 4);
        dialog.innerHTML = `<form><div class="baris total"><span>Tagihan</span><span>${rp(h.total)}</span></div>${promo.length ? `<p class="baik kecil">Promo: ${esc(promo.join(', '))}</p>` : ''}<label>Cara bayar<select name="cara">${Object.entries(s.data.cara).map(([k, n]) => `<option value="${k}">${esc(n)}</option>`).join('')}</select></label><label>Uang diterima<input name="jumlah" type="number" min="0" value="${h.total}" required></label><div class="cepat">${cepat.map((c) => `<button type="button" data-c="${c}">${rp(c)}</button>`).join('')}</div><p class="baris"><span>Kembalian</span><b id="kembali">${rp(0)}</b></p><p class="galat buruk kecil" role="alert"></p><button class="utama">Selesaikan</button><button type="button" class="tutup">Kembali ke keranjang</button></form>`;
        const f = dialog.querySelector('form');
        const kembali = () => $('#kembali').textContent = rp(Math.max(0, +f.jumlah.value - h.total));
        f.jumlah.oninput = kembali;
        f.querySelectorAll('[data-c]').forEach((b) => b.onclick = () => { f.jumlah.value = b.dataset.c; kembali(); });
        f.querySelector('.tutup').onclick = () => dialog.close();
        f.onsubmit = async (e) => {
            e.preventDefault();
            const cara = f.cara.value, uang = cara === 'tempo' ? 0 : +f.jumlah.value;
            if (cara === 'tempo' && ! s.mitra) return pesan('Pilih pelanggan dulu untuk bayar nanti.', f);
            if (cara !== 'tempo' && uang < h.total) return pesan('Uang yang diterima masih kurang.', f);
            if (cara !== 'tempo' && cara !== 'tunai' && uang > h.total) return pesan('Pembayaran non-tunai harus sama dengan tagihan.', f);
            f.querySelectorAll('button').forEach((b) => b.disabled = true);
            const kirim = { ref, baris: keranjangKirim(), bayar: [{ cara, jumlah: uang }], pelanggan: s.mitra ? +s.mitra : null, waktu: new Date().toISOString(), luring: false };
            const struk = { baris: s.keranjang.map((k) => ({ ...k })), ...hitung(), total: h.total, cara: s.data.cara[cara], uang, kembali: Math.max(0, uang - h.total), waktu: kirim.waktu };
            let nomor = null;
            if (daring) try { const { data } = await api('kasir/jual', kirim); nomor = data.nomor; struk.server = data; } catch (g) { if (g.kode !== 0) { f.querySelectorAll('button').forEach((b) => b.disabled = false); return pesan(g, f); } }
            // Tanpa jawaban server, penjualan disimpan dan dikirim lagi dengan nomor yang sama.
            await janji(toko('jual', 'readwrite').put({ ref, isi: { ...kirim, luring: true }, struk, terkirim: nomor !== null, nomor }));
            for (const k of s.keranjang) { const p = s.katalog.find((p) => p.id === k.id); if (p && p.stok !== null && k.satuan === p.satuan) p.stok = bulat(p.stok - k.qty); }
            await simpan('katalog', s.katalog);
            s.keranjang = []; s.mitra = ''; s.antre = await antre();
            layarJual(); tanda(); layarStruk({ ref, struk, nomor });
        };
        if (! dialog.open) dialog.showModal();
        f.jumlah.select();
    }
    function layarStruk(j) {
        const t = j.struk.server, r = j.struk, o = s.data.toko;
        const b = t ? t.baris.map((l) => [l.nama, l.qty, l.harga, l.disk, l.jumlah]) : r.baris.map((k) => [k.nama, k.qty, k.harga, k.disk, k.qty * k.harga * (1 - k.disk / 100)]);
        tampil(`<div class="kecil"><p style="text-align:center"><b>${esc(o.nama)}</b><br>${esc(o.alamat)}<br>${esc(o.telepon)}</p><p class="baris"><span>${esc(j.nomor ?? 'Sementara ' + j.ref.slice(0, 8).toUpperCase())}</span><span>${new Date(r.waktu).toLocaleString('id-ID', { dateStyle: 'short', timeStyle: 'short' })}</span></p>${b.map((l) => `<p class="baris"><span>${esc(l[0])}<br><small class="redup">${l[1].toLocaleString('id-ID')} x ${rp(l[2])}${l[3] ? ' -' + l[3] + '%' : ''}</small></span><span>${rp(l[4])}</span></p>`).join('')}${t?.potongan ? `<p class="baris"><span>Potongan</span><span>-${rp(t.potongan)}</span></p>` : ''}<p class="baris"><span>Pajak</span><span>${rp(t ? t.pajak : r.pajak)}</span></p><p class="baris total"><span>Total</span><span>${rp(r.total)}</span></p><p class="baris"><span>${esc(r.cara)}</span><span>${rp(r.uang)}</span></p><p class="baris"><span>Kembalian</span><b>${rp(r.kembali)}</b></p><p style="text-align:center">${esc(s.data.pesan_struk)}</p></div>${j.nomor ? '' : '<p class="buruk kecil">Tersimpan di perangkat ini. Terkirim sendiri saat tersambung.</p>'}<button type="button" class="utama" id="cetak" style="width:100%">Cetak</button>`);
        $('#cetak').onclick = () => print();
    }
    async function daftarAntre() {
        const a = (await antre()).filter((x) => ! x.terkirim);
        tampil(`<h1>Belum terkirim</h1>${a.map((j) => `<div class="item kecil"><div class="baris"><span>${new Date(j.isi.waktu).toLocaleString('id-ID', { dateStyle: 'short', timeStyle: 'short' })}</span><b>${rp(j.struk.total)}</b></div>${j.galat ? `<span class="buruk">${esc(j.galat)}</span>` : '<span class="redup">Menunggu tersambung</span>'}</div>`).join('') || '<p class="baik">Semua penjualan sudah terkirim.</p>'}<button type="button" class="utama" id="kirimSekarang" style="width:100%">Kirim sekarang</button>`);
        $('#kirimSekarang').onclick = async () => { await kirimAntrean(); daftarAntre(); };
    }
    async function tutupShift() {
        await kirimAntrean();
        if (s.antre.some((a) => ! a.terkirim)) return daftarAntre();
        let shift;
        try { shift = (await api('kasir')).data.shift; } catch (g) { return tampil(`<p class="buruk">Menutup shift perlu internet. ${esc(g.message)}</p>`); }
        if (! shift) { s.data.shift = null; await simpan('data', s.data); return gambar(); }
        dialog.innerHTML = `<form><h1>Tutup shift</h1><p class="baris"><span>${shift.transaksi} transaksi</span><b>${rp(shift.total)}</b></p><p class="baris"><span>Seharusnya di laci</span><b>${rp(shift.laci)}</b></p><label>Uang tunai dihitung<input name="kas" type="number" min="0" value="${shift.laci}" required></label><p class="galat buruk kecil" role="alert"></p><button class="utama">Tutup shift</button><button type="button" class="tutup">Batal</button></form>`;
        const f = dialog.querySelector('form');
        f.querySelector('.tutup').onclick = () => dialog.close();
        f.onsubmit = async (e) => {
            e.preventDefault();
            try { const { data } = await api('kasir/tutup', { kas: +f.kas.value }); s.data.shift = null; await simpan('data', s.data); gambar(); tampil(`<p>Shift ditutup. Selisih ${rp(data.selisih)}.</p>`); } catch (g) { pesan(g, f); }
        };
        if (! dialog.open) dialog.showModal();
    }
    async function keluar() {
        await kirimAntrean();
        if (s.antre.some((a) => ! a.terkirim)) return daftarAntre();
        await api('keluar', {}).catch(() => {});
        Object.assign(s, { akun: null, data: null, katalog: [], keranjang: [] });
        await Promise.all(['akun', 'data', 'katalog'].map((k) => simpan(k, null)));
        gambar();
    }

    // ---- Mulai ----
    (async () => {
        db = await bukaDb();
        [s.akun, s.data, s.katalog, s.antre] = await Promise.all([ambil('akun'), ambil('data'), ambil('katalog'), antre()]);
        s.katalog ??= [];
        navigator.storage?.persist?.();
        gambar();
        if ('serviceWorker' in navigator) navigator.serviceWorker.register('sw.js').catch(() => {});
        if (s.akun && navigator.onLine) { await kirimAntrean(); if (! s.keranjang.length) await segarkan().then(gambar).catch(() => {}); }
        addEventListener('online', () => { jaringan(true); kirimAntrean(); });
        addEventListener('offline', () => jaringan(false));
        setInterval(() => { if (s.akun && s.antre.some((a) => ! a.terkirim)) kirimAntrean(); }, 30000);
    })();
})();
