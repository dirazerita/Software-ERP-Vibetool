# REST API v1

Alamat dasar: `https://domain-anda/api/v1`. Buat token di **Pengaturan > Token API**. Hak token mengikuti peran pembuatnya, dan hanya token dengan pilihan "Boleh menulis data" yang bisa mengubah data.

```sh
curl https://domain-anda/api/v1/produk?cari=kopi \
  -H "Authorization: Bearer erp_xxx" -H "Accept: application/json"
```

Batasnya 120 permintaan per menit. Galat berbentuk `{"pesan": "..."}` atau, untuk isian yang salah, `{"message": "...", "errors": {...}}` dengan status 422.

## Data

| Alamat | Baca | Tulis |
|---|:-:|:-:|
| `/produk`, `/mitra`, `/prospek`, `/tiket` | ✓ | `POST`, `PUT /{id}` |
| `/proyek`, `/karyawan`, `/akun`, `/jurnal`, `/pembayaran` | ✓ | |
| `/stok` | ✓ | |
| `/dokumen/{jenis}` | ✓ | `POST` |
| `/bayar` | | `POST` |

Daftar menerima `cari`, `sejak` (tanggal perubahan terakhir), `per` (maksimal 200), dan `halaman`. Balasannya `{"data": [...], "halaman": 1, "jumlah_halaman": 3, "jumlah": 120}`. `/stok` menerima `produk` dan `gudang` berisi id.

Jenis dokumen: `penawaran`, `pesanan_jual`, `pengiriman`, `faktur_jual`, `retur_jual`, `permintaan_beli`, `rfq`, `pesanan_beli`, `penerimaan`, `faktur_beli`, `retur_beli`. Daftarnya bisa disaring dengan `status`: `draft`, `menunggu`, `ditolak`, `terbuka`, `selesai`, `batal`.

## Membuat dokumen

```sh
curl -X POST https://domain-anda/api/v1/dokumen/faktur_jual \
  -H "Authorization: Bearer erp_xxx" -H "Content-Type: application/json" -H "Accept: application/json" \
  -d '{"partner_id": 5, "reference": "WEB-1001", "posting": true, "update_stock": true,
       "lines": [{"product_id": 12, "qty": 2}]}'
```

- Harga, satuan, dan pajak diambil dari produk dan daftar harga bila tidak dikirim.
- `posting: true` langsung memposting. Dokumen yang butuh persetujuan berstatus `menunggu`.
- `reference` yang sama dianggap kiriman ulang, sehingga tidak membuat dokumen kedua.
- Aturan bisnis yang dilanggar, seperti stok kurang atau limit kredit, dibalas 422 dengan `pesan`.

Mencatat pembayaran: `POST /bayar` dengan `document_id`, `account_id` (akun kas/bank), dan bila perlu `amount`, `method`, `date`, `reference`.

## Webhook keluar

Daftarkan alamat di **Pengaturan > Webhook**. Tiap kiriman memuat header `X-ERP-Event` dan `X-ERP-Signature`, yaitu HMAC SHA-256 dari isi mentahnya dengan rahasia webhook itu:

```php
hash_equals(hash_hmac('sha256', $isiMentah, $rahasia), $_SERVER['HTTP_X_ERP_SIGNATURE'])
```

Kiriman yang gagal diulang beberapa kali. Alamat jaringan internal ditolak.

## Pemberitahuan pembayaran

Isi alamat ini di dasbor payment gateway. Alamat lengkapnya tampil di **Pengaturan > Perusahaan > Integrasi**.

- Midtrans: `/webhook/bayar/{slug}/midtrans`, diperiksa dengan `signature_key`.
- Xendit: `/webhook/bayar/{slug}/xendit`, diperiksa dengan `x-callback-token`.
