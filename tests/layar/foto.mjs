// Membuka layar utama di browser sungguhan, menyimpan fotonya, dan gagal bila ada galat JavaScript atau halaman yang melebar.
import { mkdirSync, writeFileSync } from 'node:fs';
import { chromium } from 'playwright';

const base = process.env.ALAMAT ?? 'http://127.0.0.1:8000';
const slug = 'kopi-nusantara-jaya';
const app = `/app/${slug}`;
mkdirSync('foto', { recursive: true });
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

async function foto(page, nama, penuh = true) {
    await page.waitForLoadState('networkidle').catch(() => {});
    await page.waitForTimeout(350);
    const lebar = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    if (lebar > 2) catatan.push(`MELEBAR ${nama} ${lebar}px`);
    await page.screenshot({ path: `foto/${nama}.jpg`, type: 'jpeg', quality: 72, fullPage: penuh });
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

const p = await konteks({ viewport: { width: 1440, height: 900 } });
await buka(p, '/app/login', '00-masuk');
await masuk(p, 'Pemilik');
for (const [u, n] of layar) await buka(p, app + u, 'd-' + n);

// Daftar, rincian, dan formulir diambil dari menu samping supaya alamatnya selalu cocok.
const menu = await p.evaluate(() => [...document.querySelectorAll('.fi-sidebar a[href]')].map((a) => a.href));
writeFileSync('foto/menu.txt', [...new Set(menu)].join('\n'));
const cari = (kata) => menu.find((h) => h.endsWith('/' + kata));
for (const kata of ['faktur-jual', 'pesanan-jual', 'produk', 'perintah-produksi', 'jurnal-umum', 'karyawan', 'proyek', 'tiket', 'penggajian', 'rfq', 'aset-tetap', 'pelanggan']) {
    const alamat = cari(kata);
    if (!alamat) {
        catatan.push(`MENU tidak ada: ${kata}`);
        continue;
    }
    await p.goto(alamat);
    await foto(p, 'e-' + kata);
    const baris = p.locator('.fi-ta-row a[href]').first();
    if (await baris.count()) {
        await p.goto(await baris.getAttribute('href'));
        await foto(p, 'f-' + kata);
    }
}
const faktur = cari('faktur-jual');
if (faktur) {
    await p.goto(faktur + '/baru');
    await foto(p, 'g-faktur-baru');
}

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
for (const [u, n] of layar) await buka(hp, app + u, 'm-' + n, false);
if (faktur) {
    await hp.goto(faktur);
    await foto(hp, 'm-faktur', false);
    await hp.goto(faktur + '/baru');
    await foto(hp, 'm-faktur-baru');
}

for (const [ukuran, w, h] of [['d', 1280, 800], ['m', 390, 844]]) {
    const t = await konteks({ viewport: { width: w, height: h }, isMobile: w < 500 });
    for (const [u, n] of [[`/toko/${slug}`, 'toko'], [`/bantuan/${slug}`, 'bantuan'], [`/karier/${slug}`, 'karier']]) await buka(t, u, `p-${n}-${ukuran}`);
    await t.goto(`${base}/toko/${slug}`);
    await t.locator('form button').filter({ hasText: /keranjang|tambah/i }).first().click().catch((e) => catatan.push('TOKO ' + e.message.slice(0, 120)));
    await buka(t, `/toko/${slug}/keranjang`, `p-keranjang-${ukuran}`);
}
await browser.close();
writeFileSync('foto/catatan.txt', catatan.join('\n') || 'bersih');
console.log(catatan.join('\n') || 'bersih');
process.exit(catatan.some((c) => /^(JS|HTTP|STATUS)/.test(c)) ? 1 : 0);
