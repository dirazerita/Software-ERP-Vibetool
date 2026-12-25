// Masuk ke pemasangan baru lewat browser sungguhan dan membuka beberapa layar. Gagal bila ada galat.
import { strict as assert } from 'node:assert';
import { chromium } from 'playwright';

const base = process.env.ALAMAT, galat = [];
const b = await chromium.launch();
const p = await b.newPage({ locale: 'id-ID' });
p.on('pageerror', (e) => galat.push('JS ' + e.message));
p.on('response', (r) => r.status() >= 400 && galat.push(`${r.status()} ${r.url()}`));
await p.goto(base + '/app/login');
assert.match(await p.locator('body').innerText(), /Dibuat Oleh : Harindra Darmawan\. Powered By Vibetool\.Id/);
assert.equal(await p.locator('a[href="https://vibetool.id"]').first().innerText(), 'Vibetool.Id');
await p.locator('input[type=email]').fill('uji@contoh.test');
await p.locator('input[type=password]').fill('kataSandi123');
await p.locator('form button[type=submit]').click();
await p.waitForURL(/\/app\/pt-uji/, { timeout: 30000 });
for (const u of ['', '/laba-rugi', '/faktur-jual/baru', '/produk', '/kasir', '/restoran', '/studio', '/pengaturan-perusahaan']) {
    const r = await p.goto(`${base}/app/pt-uji${u}`);
    assert.equal(r.status(), 200, u);
    await p.waitForLoadState('networkidle');
}
const k = await p.goto(base + '/kasir/index.html');
assert.equal(k.status(), 200);
await b.close();
assert.deepEqual(galat, []);
console.log('Browser lolos.');
