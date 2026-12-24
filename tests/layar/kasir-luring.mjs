// Kasir luring diuji di browser sungguhan: jaringan diputus, halaman dimuat ulang, berjualan, lalu tersambung lagi.
import { mkdirSync } from 'node:fs';
import { strict as assert } from 'node:assert';
import { chromium, webkit } from 'playwright';

const base = process.env.ALAMAT ?? 'http://127.0.0.1:8000';
mkdirSync('foto', { recursive: true });
const mesin = process.env.MESIN === 'webkit' ? webkit : chromium;
const browser = await mesin.launch();
const ctx = await browser.newContext({ locale: 'id-ID', timezoneId: 'Asia/Jakarta', viewport: { width: 1100, height: 780 } });
const p = await ctx.newPage();
const galat = [];
p.on('pageerror', (e) => galat.push(e.message));
p.on('response', async (r) => { if (r.url().includes('/api/') && r.status() >= 400) console.log(r.status(), r.url(), (await r.text().catch(() => '')).slice(0, 1500)); });
p.on('requestfailed', (r) => console.log('gagal', r.url(), r.failure()?.errorText));
await p.goto(base + '/kasir/index.html');
await p.fill('[name=email]', 'kasir@demo.test');
await p.fill('[name=sandi]', 'demo12345');
await p.click('button.utama');
await Promise.race([p.waitForSelector('[name=mesin]', { timeout: 30000 }), p.waitForSelector('#cari', { timeout: 30000 })]);
if (await p.locator('[name=mesin]').count()) { await p.fill('[name=kas]', '100000'); await p.click('button.utama'); }
await p.waitForSelector('#cari');
await p.evaluate(() => navigator.serviceWorker.ready.then(() => true));
await p.reload();
await p.waitForSelector('#cari');

const api = (jalur) => p.evaluate(async (jalur) => {
    const db = await new Promise((ok) => { const r = indexedDB.open('kasir'); r.onsuccess = () => ok(r.result); });
    const akun = await new Promise((ok) => { const r = db.transaction('isi').objectStore('isi').get('akun'); r.onsuccess = () => ok(r.result); });
    return (await fetch('../api/v1/ponsel/' + jalur, { headers: { Authorization: 'Bearer ' + akun.token, Accept: 'application/json' } })).json();
}, jalur);
const awal = (await api('kasir')).data.shift.transaksi;

async function jual(nama) {
    await p.locator('.barang button', { hasText: /stok/ }).first().click();
    await p.locator('.barang button', { hasText: /stok/ }).nth(1).click();
    await p.click('#bayar');
    await p.waitForSelector('dialog form [name=jumlah]');
    if (nama) await p.screenshot({ path: `foto/${nama}-bayar.jpg`, type: 'jpeg', quality: 70 });
    await p.click('dialog button.utama');
    await p.waitForSelector('#cetak');
    if (nama) await p.screenshot({ path: `foto/${nama}-struk.jpg`, type: 'jpeg', quality: 70 });
    await p.click('dialog .tutup');
}
await jual('l-daring');
console.log(await p.evaluate(() => document.querySelector('#jaringan').textContent), awal, JSON.stringify((await api('kasir')).data.shift));
assert.equal((await api('kasir')).data.shift.transaksi, awal + 1, 'penjualan saat tersambung langsung masuk');

await ctx.setOffline(true);
await p.reload();
await p.waitForSelector('#cari');
await jual('l-luring');
await jual();
await p.waitForSelector('text=2 belum terkirim');
await p.screenshot({ path: 'foto/l-kasir-luring.jpg', type: 'jpeg', quality: 70 });
if (process.env.MESIN !== 'webkit') await p.screenshot({ path: 'docs/gambar/l-kasir-luring.jpg', type: 'jpeg', quality: 60 });
await p.reload();
await p.waitForSelector('text=2 belum terkirim');

await ctx.setOffline(false);
await p.evaluate(() => dispatchEvent(new Event('online')));
await p.waitForFunction(() => ! document.querySelector('#lihatAntre'), null, { timeout: 30000 });
assert.equal((await api('kasir')).data.shift.transaksi, awal + 3, 'dua penjualan luring masuk tepat sekali');
await p.click('#tutup');
await p.waitForSelector('dialog [name=kas]');
await p.click('dialog button.utama');
await p.waitForSelector('text=Selisih Rp 0');
await p.click('dialog .tutup');
// Bahasa Inggris.
for (const [kode, teks] of [['en', 'Open shift'], ['ms', 'Buka syif'], ['zh', '开班']]) {
    await p.selectOption('#bahasa', kode);
    await p.waitForSelector('text=' + teks);
    assert.equal(await p.locator('text=Buka shift').count(), 0);
}
assert.deepEqual(galat, []);
await browser.close();
console.log('Kasir luring lolos.');
