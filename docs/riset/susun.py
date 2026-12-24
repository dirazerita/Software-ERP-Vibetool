"""Menyusun perbandingan-fitur.md dari data riset. Jalankan: python3 docs/riset/susun.py"""
import json
import os

here = os.path.dirname(os.path.abspath(__file__))
read = lambda n: json.load(open(os.path.join(here, n), encoding='utf-8'))
tax, lokal, luar, st = read('taksonomi.json'), read('indonesia.json'), read('internasional.json'), read('status.json')
keys = [k for g in tax.values() for k in g]
semua = lokal['produk'] + luar['produk']
PENDEK = {'Microsoft Dynamics 365 Business Central': 'Business Central', 'Infor CloudSuite Industrial (SyteLine & Enterprise/LN)': 'Infor CSI/LN', 'SAP S/4HANA Cloud Public Edition': 'S/4HANA Public', 'Zahir (Accounting / ERP)': 'Zahir', 'Oracle NetSuite': 'NetSuite', 'Acumatica Cloud ERP': 'Acumatica', 'SAP Business One': 'SAP B1', 'Mekari Jurnal ERP': 'Mekari Jurnal', 'ScaleOcean Atlas': 'ScaleOcean'}
nama = lambda p: PENDEK.get(p['nama'], p['nama'])
sel = lambda t: str(t).replace('|', '/').replace('\n', ' ')
ours = {k: 'belum' if k in st['belum'] else 'menunggu' if k in st['menunggu'] else 'sebagian' if k in st['sebagian'] else 'jadi' for k in keys}
TANDA = {'jadi': '✅', 'menunggu': '🔑', 'sebagian': '🟡', 'belum': '❌'}
n = {s: sum(v == s for v in ours.values()) for s in TANDA}
o = []
w = o.append
w('# Perbandingan fitur ERP\n')
w(f'Riset Desember 2026: {len(lokal["produk"])} produk Indonesia dan {len(luar["produk"])} produk internasional, dibandingkan pada {len(keys)} fitur. Berkas ini dibuat oleh `susun.py` dari data JSON di folder yang sama, jadi perbaiki datanya, lalu jalankan ulang.\n')
w('## Cara membaca\n')
w('- Tanda di kolom pesaing menaut ke halaman resmi tempat fiturnya disebut. **✓** tersedia, **+** lewat paket, modul, atau aplikasi tambahan.')
w('- Kosong berarti **tidak ditemukan di halaman yang dibaca**, bukan berarti produknya pasti tidak punya.')
w('- Halaman dibaca sebagai teks. Beberapa situs panjang terpotong dan beberapa tidak bisa dibuka; daftarnya ada di bagian akhir.')
w('- Yang dibandingkan adalah ada atau tidaknya fitur, bukan kedalaman, kinerja, atau dukungannya. Produk seperti SAP, NetSuite, dan Odoo jauh lebih matang di banyak fitur yang sama-sama bertanda ada.')
w(f'- Kolom **Kami** menilai aplikasi di repo ini: ✅ jadi ({n["jadi"]}), 🔑 jadi dan diuji dengan layanan tiruan, tetapi perlu akun resmi untuk dipakai dan diuji sungguhan ({n["menunggu"]}), 🟡 sebagian ({n["sebagian"]}), ❌ belum ({n["belum"]}).\n')
w('## Ringkasan\n')
w('| Produk | Asal | Fitur ditemukan | Sasaran | Harga di situsnya |\n|---|---|---:|---|---|')
rows = sorted([(len([k for k in p['fitur'] if k in keys]), p, a) for a, d in (('Indonesia', lokal), ('Luar', luar)) for p in d['produk']], key=lambda r: -r[0])
w(f'| **ERP Vibetool (repo ini)** | Indonesia | **{n["jadi"]} jadi + {n["menunggu"]} menunggu akun** | UMKM sampai menengah | Kode sendiri |')
for c, p, a in rows:
    harga = sel(p.get('harga') or 'Tidak dicantumkan')
    w(f'| [{sel(p["nama"])}]({p["situs"]}) | {a} | {c} | {sel(p.get("target") or "")} | ' + (f'[{harga}]({p["harga_url"]})' if p.get('harga_url') else harga) + ' |')
w('\nJumlah di atas tidak menunjukkan aplikasi mana yang terbaik. Ia hanya menghitung berapa dari daftar ini yang disebut di halaman yang terbaca.\n')
w('## Fitur khas pesaing yang sudah ditambahkan\n')
w(f'{len(st["khas"])} fitur ini tidak masuk hitungan di atas karena hanya dimiliki sebagian produk.\n')
o.extend(f'- {TANDA[x["status"]]} **{x["nama"]}:** {x["ket"]}.' for x in st['khas'])
w('\n## Yang masih lebih baik di pesaing\n')
o.extend('- ' + x for x in st['unggul'])
w('\n## Rincian per fitur\n')
for g, fs in tax.items():
    w(f'### {g}\n')
    for judul, d in (('Produk Indonesia', lokal), ('Produk internasional', luar)):
        ps = d['produk']
        w(f'**{judul}**\n')
        w('| Fitur | Kami | ' + ' | '.join(nama(p) for p in ps) + ' |\n|---|:-:|' + ':-:|' * len(ps))
        for k, label in fs.items():
            c = []
            for p in ps:
                f = p['fitur'].get(k)
                c.append(f'[{"✓" if f["s"] == "ya" else "+"}]({f["u"]})' if f else '')
            w(f'| {sel(label)} | {TANDA[ours[k]]} | ' + ' | '.join(c) + ' |')
        w('')
    notes = [(fs[k], st['menunggu'].get(k) or st['sebagian'].get(k) or st['belum'].get(k) or st['catatan'].get(k)) for k in fs]
    notes = [x for x in notes if x[1]]
    if notes:
        w('Catatan tentang aplikasi ini:\n')
        o.extend(f'- **{a}:** {b}.' for a, b in notes)
        w('')
w('## Fitur khas tiap pesaing\n')
for p in semua:
    if p.get('fitur_khas'):
        w(f'- **{p["nama"]}:** ' + ', '.join(f'[{sel(x["n"])}]({x["u"]})' if x.get('u') else sel(x['n']) for x in p['fitur_khas']) + '.')
w('\n## Produk lain yang ditemukan\n')
o.extend(f'- [{sel(x["nama"])}]({x["u"]})' if x.get('u') else f'- {sel(x["nama"])}' for x in lokal['lainnya'] + luar['lainnya'])
w('\n## Halaman yang tidak bisa dibaca\n')
o.extend(f'- {x["url"]}: {sel(x["sebab"])}' for x in lokal['gagal_dibaca'] + luar['gagal_dibaca'])
w('\n## Halaman yang dibaca\n')
for p in semua:
    w(f'- **{p["nama"]}:** ' + ', '.join(f'[{i}]({u})' for i, u in enumerate(p.get('halaman_dibaca', []), 1)))
open(os.path.join(here, 'perbandingan-fitur.md'), 'w', encoding='utf-8').write('\n'.join(o) + '\n')
print(n, len(o), 'baris')
