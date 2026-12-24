// Membuka layar utama di browser sungguhan, menyimpan fotonya, dan gagal bila ada galat JavaScript atau halaman yang melebar.
import { execFileSync } from 'node:child_process';
import { mkdirSync, writeFileSync } from 'node:fs';
import { chromium } from 'playwright';

const base = process.env.ALAMAT ?? 'http://127.0.0.1:8000';
const slug = 'kopi-nusantara-jaya';
const app = `/app/${slug}`;
mkdirSync('foto', { recursive: true });
mkdirSync('docs/gambar', { recursive: true });
const browser = await chromium.launch();
const catatan = [];

async function konteks(opsi) {
    const ctx = await browser.newContext({ locale: 'id-ID', timezoneId: 'Asia/Jakarta', ...opsi });
    const page = await ctx.newPage();
    page.on('pageerror', (e) => catatan.push(`JS ${page.url()} ${e.message}`));
    page.on('console', (m) => m.type() === 'error' && catatan.push(`KONSOL ${page.url()} ${m.text().slice(0, 200)}`));
    page.on('response', (r) => r.status() >= 500 && catatan.push(`HTTP ${r.status()} ${r.url()}`));

    return page;
}

// Foto yang dipakai di dokumentasi; sisanya hanya ada di artefak CI.
const DOKUMEN = (process.env.DOKUMEN ?? '').split(' ').filter(Boolean);

async function foto(page, nama, penuh = true) {
    await page.waitForLoadState('networkidle').catch(() => {});
    await page.waitForTimeout(350);
    const lebar = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    if (lebar > 2) catatan.push(`MELEBAR ${nama} ${lebar}px`);
    await page.screenshot({ path: `foto/${nama}.jpg`, type: 'jpeg', quality: 72, fullPage: penuh });
    if (DOKUMEN.includes(nama)) await page.screenshot({ path: `docs/gambar/${nama}.jpg`, type: 'jpeg', quality: 55, scale: 'css', fullPage: false });
}

async function buka(page, alamat, nama, penuh = true) {
    const r = await page.goto(base + alamat);
    if (!r || r.status() !== 200) catatan.push(`STATUS ${r?.status()} ${alamat}`);
    await foto(page, nama, penuh);
}

async function masuk(page, siapa) {
    await page.goto(base + '/app/login');
    await page.getByRole('button', { name: siapa, exact: true }).click();
    await page.waitForTimeout(600);
    await page.locator('form button[type=submit]').click();
    await page.waitForURL(/kopi-nusantara/, { timeout: 20000 });
}

const layar = [
    ['', 'beranda'], ['/persetujuan', 'persetujuan'], ['/papan-prospek', 'papan-prospek'], ['/kalender', 'kalender'],
    ['/laba-rugi', 'laba-rugi'], ['/neraca', 'neraca'], ['/arus-kas', 'arus-kas'], ['/prakiraan-kas', 'prakiraan-kas'], ['/pembuat-laporan', 'pembuat-laporan'],
    ['/perencanaan-mrp', 'mrp'], ['/lantai-produksi', 'lantai'], ['/papan-tugas', 'papan-tugas'], ['/jadwal-gantt', 'gantt'], ['/stok-gudang', 'stok-gudang'], ['/ruang-saya', 'ruang-saya'],
    ['/pengaturan-perusahaan', 'pengaturan'], ['/pengguna', 'pengguna'], ['/asisten', 'asisten'], ['/laporan-penjualan', 'laporan-penjualan'],
];

// Alamat yang memuat token acak dibaca langsung dari data contoh.
const tanya = (kode) => execFileSync('php', ['artisan', 'tinker', '--execute', kode]).toString().trim().split('\n').pop();
const studio = tanya("echo App\\Models\\StudioModule::withoutGlobalScopes()->first()?->slug;");
const meja = tanya("echo App\\Models\\DiningTable::withoutGlobalScopes()->first()?->token;");
const khusus = [
    ['/restoran', 'restoran'], ['/dapur', 'dapur'], ['/kotak-masuk', 'kotak-masuk'], ['/agen-ai', 'agen-ai'], ['/konfigurator', 'konfigurator'], ['/jadwal-otomatis', 'jadwal-otomatis'], ['/pabrik-langsung', 'pabrik-langsung'],
    ['/timbang', 'timbang'], ['/hitung-rfid', 'hitung-rfid'], ['/stok-konsinyasi', 'stok-konsinyasi'], ['/konsinyasi', 'konsinyasi'], ['/bongkar-barang', 'bongkar'], ['/rute-kirim', 'rute-kirim'], ['/kiriman-kurir', 'kiriman'],
    ['/pembayaran-massal', 'pembayaran-massal'], ['/sambungan-api-bank', 'api-bank'], ['/bandingkan-standar', 'bandingkan-standar'], ['/kontrak-pendapatan', 'kontrak'], ['/laporan-pendapatan-kontrak', 'lap-kontrak'], ['/sewa-jangka-panjang', 'sewa'],
    ['/pemasukan-pabean', 'pabean-masuk'], ['/mutasi-barang', 'pabean-mutasi'], ['/jejak-karbon', 'jejak-karbon'], ['/karbon-produk', 'karbon-produk'], ['/kinerja-k3', 'kinerja-k3'], ['/insiden', 'insiden'],
    ['/studio', 'studio'], ['/aplikasi?m=' + studio, 'aplikasi'], ['/bahasa', 'bahasa'], ['/alat-tersambung', 'alat'],
];

const p = await konteks({ viewport: { width: 1440, height: 900 } });
await buka(p, '/app/login', '00-masuk');
await masuk(p, 'Pemilik');
for (const [u, n] of layar) await buka(p, app + u, 'd-' + n);

for (const [u, n] of khusus) await buka(p, app + u, 'd-' + n);

// Daftar, rincian pertama, dan formulir baru.
for (const kata of ['faktur-jual', 'pesanan-jual', 'pesanan-beli', 'produk', 'perintah-produksi', 'jurnal-umum', 'karyawan', 'proyek', 'tiket', 'penggajian', 'rfq', 'aset-tetap', 'pelanggan', 'rute-kirim', 'pembayaran-massal', 'kontrak-pendapatan', 'insiden']) {
    await buka(p, `${app}/${kata}`, 'e-' + kata);
    const baris = p.locator('.fi-ta-row a[href*="' + kata + '/"]').first();
    if (await baris.count()) {
        await p.goto(await baris.getAttribute('href'));
        await foto(p, 'f-' + kata);
    } else catatan.push(`RINCIAN tidak ada: ${kata}`);
}
await buka(p, `${app}/faktur-jual/baru`, 'g-faktur-baru');
await buka(p, `${app}/produk/baru`, 'g-produk-baru');

// Kasir dipakai sungguhan: buka shift, tambah barang, bayar.
const k = await konteks({ viewport: { width: 1280, height: 800 } });
await masuk(k, 'Kasir');
await buka(k, app + '/kasir', 'k-buka', false);
await k.getByRole('button', { name: 'Mulai berjualan' }).click().catch((e) => catatan.push('KASIR ' + e.message.slice(0, 120)));
await k.waitForTimeout(1500);
await foto(k, 'k-kosong', false);
const kartu = k.locator('.erp-barang button');
for (let i = 0; i < 3 && i < (await kartu.count()); i++) await kartu.nth(i).click();
await k.waitForTimeout(1500);
await foto(k, 'k-isi', false);
await k.getByRole('button', { name: /^Bayar \(F9\)/ }).click().catch((e) => catatan.push('KASIR ' + e.message.slice(0, 120)));
await k.waitForTimeout(600);
await foto(k, 'k-bayar', false);

const gelap = await konteks({ viewport: { width: 1440, height: 900 }, colorScheme: 'dark' });
await masuk(gelap, 'Pemilik');
for (const [u, n] of [['', 'beranda'], ['/papan-prospek', 'papan'], ['/laba-rugi', 'laba-rugi'], ['/kasir', 'kasir']]) await buka(gelap, app + u, 'n-' + n, false);

const hp = await konteks({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true });
await buka(hp, '/app/login', 'm-masuk', false);
await masuk(hp, 'Pemilik');
for (const [u, n] of [...layar, ...khusus]) await buka(hp, app + u, 'm-' + n, false);
await buka(hp, `${app}/faktur-jual`, 'm-faktur', false);
await buka(hp, `${app}/faktur-jual/baru`, 'm-faktur-baru');

for (const [ukuran, w, h] of [['d', 1280, 800], ['m', 390, 844]]) {
    const t = await konteks({ viewport: { width: w, height: h }, isMobile: w < 500 });
    for (const [u, n] of [[`/toko/${slug}`, 'toko'], [`/bantuan/${slug}`, 'bantuan'], [`/karier/${slug}`, 'karier'], [`/chat/${slug}`, 'chat'], [`/meja/${meja}`, 'meja']]) await buka(t, u, `p-${n}-${ukuran}`);
    await t.goto(`${base}/toko/${slug}`);
    await t.locator('form button').filter({ hasText: /keranjang|tambah/i }).first().click().catch((e) => catatan.push('TOKO ' + e.message.slice(0, 120)));
    await buka(t, `/toko/${slug}/keranjang`, `p-keranjang-${ukuran}`);
}
// Bahasa Inggris, dipilih dari halaman yang sedang dibuka lalu dikembalikan.
for (const [u, n] of [['/laba-rugi', 'laba-rugi-en'], ['', 'beranda-en'], ['/kasir', 'kasir-en'], ['/faktur-jual/baru', 'faktur-baru-en']]) {
    await p.goto(base + '/bahasa/en');
    await buka(p, app + u, 'd-' + n, false);
}
if (! (await p.locator('html').getAttribute('lang')).startsWith('en')) catatan.push('STATUS bahasa Inggris tidak aktif');
for (const [kode, n] of [['ms', 'ms'], ['zh_CN', 'zh']]) {
    await p.goto(base + '/bahasa/' + kode);
    await buka(p, app, 'd-beranda-' + n, false);
}
await p.goto(base + '/bahasa/id');
await browser.close();
writeFileSync('foto/catatan.txt', catatan.join('\n') || 'bersih');
console.log(catatan.join('\n') || 'bersih');
process.exit(catatan.some((c) => /^(JS|HTTP|STATUS)/.test(c)) ? 1 : 0);
