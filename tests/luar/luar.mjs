// Menguji dengan layanan sungguhan, bukan tiruan: Keycloak untuk masuk dengan akun kantor (OpenID Connect), Mailpit untuk email (SMTP).
import { strict as assert } from 'node:assert';

const erp = 'http://127.0.0.1:8000', surat = 'http://127.0.0.1:8025';

// Server pengembangan PHP kadang menutup sambungan yang dipakai ulang; permintaan itu belum sampai, jadi aman dicoba sekali lagi.
const ambil = (url, opsi) => fetch(url, opsi).catch((e) => { if (e.cause?.code !== 'UND_ERR_SOCKET') throw e; return fetch(url, opsi); });

// Peramban kecil: menyimpan kuki per alamat dan mengikuti pengalihan.
function peramban() {
    const kuki = {};
    const buka = async (url, opsi = {}) => {
        for (let i = 0; i < 12; i++) {
            const asal = new URL(url).origin;
            kuki[asal] ??= {};
            const r = await ambil(url, { ...opsi, redirect: 'manual', headers: { ...opsi.headers, Cookie: Object.entries(kuki[asal]).map(([k, v]) => `${k}=${v}`).join('; ') } });
            for (const c of r.headers.getSetCookie()) { const [k, ...v] = c.split(';')[0].split('='); kuki[asal][k] = v.join('='); }
            if (r.status < 300 || r.status >= 400) return { url, status: r.status, teks: await r.text() };
            url = new URL(r.headers.get('location'), url).href;
            opsi = {};
        }
        throw new Error('Terlalu banyak pengalihan: ' + url);
    };
    return buka;
}
async function masuk(nama) {
    const buka = peramban();
    const awal = await buka(erp + '/masuk/oidc');
    assert.match(awal.url, /realms\/uji/, 'dibawa ke Keycloak');
    const aksi = awal.teks.match(/<form[^>]*action="([^"]+)"/)[1].replaceAll('&amp;', '&');
    return { buka, hasil: await buka(aksi, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ username: nama, password: 'sandi-uji' }) }) };
}

const { buka, hasil } = await masuk('keuangan');
assert.equal(hasil.status, 200);
assert.match(hasil.url, /\/app\/(?!login)/, 'masuk ke aplikasi, bukan kembali ke halaman masuk: ' + hasil.url);
assert.match(hasil.teks, /Kopi Nusantara Jaya/);
assert.match((await buka(erp + '/app')).url, /\/app\/(?!login)/);
console.log('SSO lolos:', hasil.url);

const lain = await masuk('orang');
assert.match(lain.hasil.url, /\/app\/login/, 'email yang tidak terdaftar ditolak');
console.log('SSO menolak akun yang tidak terdaftar.');

// SAML: jawaban Keycloak berupa formulir yang mengirim dirinya sendiri, jadi dikirim di sini.
async function masukSaml(nama) {
    const buka = peramban();
    const awal = await buka(erp + '/masuk/saml');
    assert.match(awal.url, /realms\/uji/, 'dibawa ke Keycloak: ' + awal.url);
    const aksi = awal.teks.match(/<form[^>]*action="([^"]+)"/)[1].replaceAll('&amp;', '&');
    const jawab = await buka(aksi, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ username: nama, password: 'sandi-uji' }) });
    const isi = Object.fromEntries([...jawab.teks.matchAll(/<input[^>]*name="(SAMLResponse|RelayState)"[^>]*value="([^"]*)"/gi)].map((m) => [m[1], m[2]]));
    assert.ok(isi.SAMLResponse && isi.RelayState, 'Keycloak menjawab dengan SAMLResponse: ' + jawab.teks.slice(0, 400));
    const kirim = () => buka(erp + '/masuk/saml/terima', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams(isi) });
    return { hasil: await kirim(), kirim };
}
const saml = await masukSaml('keuangan');
assert.match(saml.hasil.url, /\/app\/(?!login)/, 'SAML masuk ke aplikasi: ' + saml.hasil.url + saml.hasil.teks.match(/role="alert">([^<]*)/)?.[1]);
assert.match(saml.hasil.teks, /Kopi Nusantara Jaya/);
assert.match((await masukSaml('orang')).hasil.url, /\/app\/login/, 'SAML menolak email yang tidak terdaftar');
console.log('SAML lolos.');

const kotak = await (await fetch(surat + '/api/v1/messages')).json();
const m = kotak.messages.find((x) => x.Subject === 'Uji kirim');
assert.ok(m, 'email sampai: ' + JSON.stringify(kotak.messages.map((x) => x.Subject)));
assert.equal(m.To[0].Address, 'pelanggan@contoh.test');
assert.equal(m.From.Name, 'Kopi Nusantara Jaya');
assert.match((await (await fetch(surat + '/api/v1/message/' + m.ID)).json()).Text, /Faktur Anda/);
console.log('Email SMTP lolos.');

// Kotak masuk email: surat di server IMAP sungguhan sudah ditarik oleh erp:sinkron, lalu balasannya dikirim lewat SMTP.
const balas = kotak.messages.find((x) => x.Subject === 'Re: Tanya stok kopi');
assert.ok(balas, 'balasan kotak masuk sampai: ' + JSON.stringify(kotak.messages.map((x) => x.Subject)));
assert.equal(balas.To[0].Address, 'budi@contoh.test');
console.log('Email masuk (IMAP) dan balasannya lolos.');
