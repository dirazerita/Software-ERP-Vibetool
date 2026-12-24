# ERP Vibetool

Software ERP berbahasa Indonesia untuk usaha dagang, produksi, dan jasa: akuntansi, penjualan, kasir, pembelian, gudang, manufaktur, SDM, penggajian, proyek, dan layanan pelanggan dalam satu aplikasi web.

**Dibuat Oleh : Harindra Darmawan. Powered By [Vibetool.Id](https://vibetool.id)**

![Beranda](docs/gambar/d-beranda.jpg)

## Coba di komputer sendiri

Perlu PHP 8.3+ (ekstensi `intl`, `gd`, `zip`, `pdo_sqlite`) dan Composer. Node.js tidak wajib karena berkas tampilannya sudah ada di repo.

```sh
git clone https://github.com/dirazerita/Software-ERP-Vibetool.git
cd Software-ERP-Vibetool
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed --force
php artisan serve
```

Ubah `ERP_DEMO=false` menjadi `ERP_DEMO=true` di `.env` supaya tombol akun contoh muncul di halaman masuk, lalu buka <http://localhost:8000>.

Semua akun contoh memakai kata sandi `demo12345`:

| Email | Peran |
|---|---|
| `pemilik@demo.test` | Pemilik, semua akses |
| `keuangan@demo.test` | Keuangan |
| `sales@demo.test` | Penjualan |
| `gudang@demo.test` | Gudang |
| `produksi@demo.test` | Produksi |
| `hrd@demo.test` | HRD |
| `kasir@demo.test` | Kasir |

Data contohnya perusahaan kopi dengan transaksi enam bulan. Halaman tanpa login: `/toko/kopi-nusantara-jaya`, `/bantuan/kopi-nusantara-jaya`, dan `/karier/kopi-nusantara-jaya`.

## Pasang untuk dipakai sungguhan

1. Buat database MySQL 8 atau PostgreSQL, lalu isi bagian `DB_` di `.env`. Isi juga `APP_URL` dengan alamat `https://` dan bagian `MAIL_`. Biarkan `ERP_DEMO=false`.
2. Arahkan domain ke folder `public`. Folder lain tidak boleh bisa dibuka dari internet.
3. Jalankan:

   ```sh
   composer install --no-dev --optimize-autoloader
   php artisan key:generate
   php artisan erp:pasang
   php artisan optimize
   ```

   `erp:pasang` menanyakan nama, email, kata sandi, dan nama perusahaan. Jangan jalankan `--seed`, karena itu mengisi data contoh.
4. Pasang satu cron, tiap menit:

   ```sh
   * * * * * cd /lokasi/aplikasi && php artisan schedule:run >> /dev/null 2>&1
   ```

   Cron ini mengirim email, WhatsApp, dan webhook, serta menjalankan transaksi berulang, penyusutan, dan pengingat harian.

Di hosting bersama seperti Hostinger, langkahnya sama lewat SSH dan menu Cron Jobs. Simpan cadangan database dan folder `storage/app` setiap hari, dan simpan `APP_KEY`: kunci itu dipakai untuk membuka data rahasia yang dienkripsi.

Memperbarui: `git pull`, `composer install --no-dev --optimize-autoloader`, `php artisan migrate --force`, `php artisan optimize`.

## Isi aplikasi

| Modul | Isi |
|---|---|
| Akuntansi | Jurnal, buku besar, neraca, laba rugi, arus kas, kas/bank, giro, rekonsiliasi mutasi, aset, amortisasi, anggaran, pusat biaya, multi mata uang, tutup buku, konsolidasi, PPN, ekspor XML Coretax |
| Penjualan & CRM | Prospek, kalender, kampanye, penawaran, pesanan, surat jalan, faktur, uang muka, retur, daftar harga, promo, limit kredit, komisi, langganan, toko online, impor pesanan marketplace |
| Kasir | Shift, pindai barcode, bayar campuran, tahan transaksi, poin, struk |
| Pembelian | Permintaan, RFQ dan perbandingan harga, pesanan, penerimaan, pencocokan tiga arah, retur, biaya masuk, penilaian pemasok |
| Persediaan | Multi gudang dan rak, transfer, opname, lot, nomor seri, kedaluwarsa, FIFO/rata-rata, varian, paket, label barcode, tugas ambil/kemas/simpan, ramalan |
| Manufaktur | BOM bertingkat, SPK, pusat kerja, MRP, kapasitas, lantai produksi, biaya, subkontrak, mutu, perawatan, perubahan rekayasa, OEE |
| SDM & penggajian | Karyawan, absensi GPS, cuti, lembur, klaim, rekrutmen, penilaian, pelatihan, kasbon, gaji, BPJS, PPh 21 TER, THR, slip, ruang karyawan |
| Proyek & layanan | Tugas, Gantt, RAB, termin, retensi, timesheet, tiket dan SLA, servis lapangan, armada, sewa, kontrak, basis pengetahuan |
| Platform | Multi perusahaan dan cabang, peran, persetujuan bertingkat, jejak audit, verifikasi dua langkah, kolom kustom, otomasi, laporan buatan sendiri, REST API, webhook, tanda tangan, portal pelanggan |

Status tiap fitur dan perbandingannya dengan 23 ERP lain, lengkap dengan sumbernya, ada di [docs/riset/perbandingan-fitur.md](docs/riset/perbandingan-fitur.md).

## Perlu diketahui sebelum dipakai

- **Belum dicoba dengan akun asli:** Midtrans, Xendit, WhatsApp (Fonnte dan Cloud API), pengiriman email, asisten AI, dan impor XML ke Coretax. Kodenya diuji dengan layanan tiruan.
- **Tarif pajak dan BPJS** diisi dari aturan yang diketahui saat dibuat dan bisa diubah di Pengaturan. Minta akuntan memeriksanya sebelum gaji dan pajak pertama.
- **Impor marketplace** membaca berkas CSV dan mengenali banyak nama kolom, tetapi belum dicoba dengan berkas unduhan asli dari tiap marketplace.
- **Asisten AI** memakai kunci API milik perusahaan sendiri dan mengirim ringkasan angka yang boleh dilihat penanya ke layanan Claude API. Model bawaannya mensyaratkan penyimpanan data 30 hari di penyedia; modelnya bisa diganti di Pengaturan.

## Untuk pengembang

Laravel 13, Filament 5, Livewire 4, Tailwind 4. Penjelasan struktur kode ada di [CLAUDE.md](CLAUDE.md), dan API di [docs/api.md](docs/api.md).

```sh
php artisan test                 # tes dengan SQLite di memori
npm install && npm run build     # setelah mengubah resources/css
```

GitHub Actions menjalankan tes yang sama di SQLite, MySQL, dan PostgreSQL, lalu membuka layar utamanya di browser.
