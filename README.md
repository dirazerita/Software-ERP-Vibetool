# ERP Vibetool

Software ERP berbahasa Indonesia untuk usaha dagang, produksi, dan jasa: akuntansi, penjualan, kasir, pembelian, gudang, manufaktur, SDM, penggajian, proyek, dan layanan pelanggan dalam satu aplikasi web.

**Dibuat Oleh : Harindra Darmawan. Powered By [Vibetool.Id](https://vibetool.id)**

![Beranda](docs/gambar/d-beranda.jpg)

## Unduh

Paket web siap pasang dan aplikasi Android versi uji ada di [halaman rilis](https://github.com/dirazerita/Software-ERP-Vibetool/releases). Server tidak perlu Composer atau Node.js untuk paket itu; langkahnya ada di `BACA-DULU.md` di dalam zip.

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

   Cron ini mengirim email, WhatsApp, dan webhook, menarik pesanan marketplace dan mutasi bank, serta menjalankan transaksi berulang, penyusutan, dan pengingat harian.

Di hosting bersama seperti Hostinger, langkahnya sama lewat SSH dan menu Cron Jobs. Simpan cadangan database dan folder `storage/app` setiap hari, dan simpan `APP_KEY`: kunci itu dipakai untuk membuka data rahasia yang dienkripsi.

Memperbarui: `git pull`, `composer install --no-dev --optimize-autoloader`, `php artisan migrate --force`, `php artisan optimize`.

## Isi aplikasi

| Modul | Isi |
|---|---|
| Akuntansi | Jurnal, buku besar, neraca, laba rugi, arus kas, kas/bank, giro, rekonsiliasi dan mutasi bank otomatis, aset, amortisasi, anggaran, pusat biaya, multi mata uang, tutup buku, konsolidasi, beberapa standar akuntansi, sewa, pendapatan kontrak PSAK 72/115, pembayaran massal dan API bank, PPN, bukti potong PPh, XML Coretax, e-Faktur lewat Klikpajak |
| Penjualan & CRM | Prospek, kalender, kampanye, penawaran, pesanan, surat jalan, faktur, uang muka, retur, daftar harga, promo, limit kredit, komisi, langganan, konfigurator produk, dropship, rute kirim, kurir dan resi, toko online, sinkron Shopee, Tokopedia & Shop, Lazada, dan Blibli, kotak masuk WhatsApp, email, dan obrolan situs |
| Kasir | Shift, pindai barcode, bayar campuran, tahan transaksi, poin, struk, kasir luring, restoran dengan meja, layar dapur, dan pesan lewat QR |
| Pembelian | Permintaan, RFQ dan perbandingan harga, pesanan, penerimaan, pencocokan tiga arah, retur, biaya masuk, penilaian dan portal pemasok |
| Persediaan | Multi gudang dan rak, transfer, opname, lot, nomor seri, kedaluwarsa, FIFO/rata-rata, varian, paket, label barcode, tugas ambil/kemas/simpan, ramalan, konsinyasi, RFID, timbangan, kawasan berikat |
| Manufaktur | BOM bertingkat, SPK, pusat kerja, MRP, kapasitas, lantai produksi, biaya, subkontrak, mutu, perawatan, perubahan rekayasa, OEE, jadwal otomatis, bongkar barang, mesin dan sensor tersambung |
| SDM & penggajian | Karyawan, absensi GPS, foto, dan mesin sidik jari, cuti, lembur, klaim, rekrutmen, penilaian, kursus online, kasbon, gaji, BPJS, PPh 21 TER, THR, slip, ruang karyawan |
| Proyek & layanan | Tugas, Gantt, RAB, termin, retensi, timesheet, tiket dan SLA, servis lapangan, armada, sewa, kontrak, basis pengetahuan |
| Lingkungan & K3 | Emisi karbon cakupan 1, 2, dan 3, jejak karbon produk, insiden, izin kerja, risiko, inspeksi, APD, limbah |
| Platform | Multi perusahaan dan cabang, peran, persetujuan bertingkat, jejak audit, verifikasi dua langkah, SSO (OpenID Connect dan SAML), bahasa Indonesia, Inggris, Melayu, Mandarin, dan bahasa unggahan, obrolan, kolom kustom, Studio untuk membuat aplikasi tanpa kode, agen AI, otomasi, laporan buatan sendiri, REST API, webhook, tanda tangan, segel digital PDF, portal pelanggan |

![Layar restoran](docs/gambar/d-restoran.jpg)

![Jadwal produksi otomatis](docs/gambar/d-jadwal-otomatis.jpg)

### Di ponsel dan tanpa internet

- **Android:** aplikasi asli di folder [android](android/README.md), berisi kasir yang tetap jalan tanpa internet, absen, cuti, persetujuan, dan cek stok.
- **iPhone dan iPad:** aplikasi asli dengan isi yang sama di folder [ios](ios/README.md). Untuk memasangnya dari App Store perlu akun Apple Developer Anda.
- **Tablet, laptop, dan ponsel tanpa pasang aplikasi:** buka `/kasir/index.html` sekali saat tersambung, lalu pasang ke layar utama. Kasirnya tetap bisa berjualan tanpa internet dan mengirim penjualannya saat tersambung lagi.

<img src="docs/gambar/a-kasir.jpg" width="200" alt="Kasir di aplikasi Android"> <img src="docs/gambar/a-luring.jpg" width="200" alt="Kasir Android tanpa internet"> <img src="docs/gambar/a-persetujuan.jpg" width="200" alt="Persetujuan di aplikasi Android">

<img src="docs/gambar/i-beranda.jpg" width="200" alt="Beranda di aplikasi iPhone"> <img src="docs/gambar/i-kasir.jpg" width="200" alt="Kasir di aplikasi iPhone"> <img src="docs/gambar/i-luring.jpg" width="200" alt="Kasir iPhone tanpa internet">

![Kasir luring di browser](docs/gambar/l-kasir-luring.jpg)

Status tiap fitur dan perbandingannya dengan 23 ERP lain, lengkap dengan sumbernya, ada di [docs/riset/perbandingan-fitur.md](docs/riset/perbandingan-fitur.md).

## Perlu diketahui sebelum dipakai

- **Belum dicoba dengan akun asli:** Midtrans, Xendit, WhatsApp, asisten AI, agen AI, Shopee, Tokopedia & Shop, Lazada, Blibli, API bank, Biteship, RajaOngkir, Moota, Klikpajak, Mekari Sign, dan impor XML ke Coretax. Kodenya diuji dengan layanan tiruan. Daftar akun yang diperlukan ada di [docs/akun-yang-diperlukan.md](docs/akun-yang-diperlukan.md).
- **Belum dicoba dengan alat asli:** mesin absensi, mesin pabrik, pembaca RFID, timbangan, dan kamera iPhone. Cara menyambungkannya ada di [docs/alat.md](docs/alat.md).
- **Terjemahan** Inggris, Melayu, dan Mandarin belum diperiksa penutur asli. Perbaikannya bisa diunggah di **Pengaturan > Bahasa lain**.
- **Moota** membaca mutasi dengan akses internet banking yang didaftarkan di layanan mereka. Pertimbangkan dulu, atau pakai impor CSV/MT940.
- **SSO** diatur di `.env`; contohnya ada di `.env.example`. Hanya pengguna yang sudah ditambahkan pemilik yang bisa masuk.
- **SQLite** cocok untuk mencoba. Bila tetap dipakai, buat cadangannya dengan `sqlite3 database/database.sqlite ".backup cadangan.sqlite"`, bukan menyalin berkasnya langsung.
- **Tarif pajak dan BPJS** diisi dari aturan yang diketahui saat dibuat dan bisa diubah di Pengaturan. Minta akuntan memeriksanya sebelum gaji dan pajak pertama.
- **Impor berkas marketplace** membaca berkas CSV dan mengenali banyak nama kolom, tetapi belum dicoba dengan berkas unduhan asli dari tiap marketplace.
- **Asisten AI** memakai kunci API milik perusahaan sendiri dan mengirim ringkasan angka yang boleh dilihat penanya ke layanan Claude API. Model bawaannya mensyaratkan penyimpanan data 30 hari di penyedia; modelnya bisa diganti di Pengaturan.

## Untuk pengembang

Laravel 13, Filament 5, Livewire 4, Tailwind 4. Penjelasan struktur kode ada di [CLAUDE.md](CLAUDE.md), dan API di [docs/api.md](docs/api.md).

```sh
php artisan test                 # tes dengan SQLite di memori
npm install && npm run build     # setelah mengubah resources/css
```

GitHub Actions menjalankan tes yang sama di SQLite, MySQL, dan PostgreSQL, membuka layar utamanya di browser, menguji kasir luring di Chromium dan WebKit, menguji SSO dan email dengan Keycloak, Mailpit, dan GreenMail, serta menguji aplikasi Android di emulator dan aplikasi iPhone di simulator.

## Lisensi

[MIT](LICENSE), hak cipta 2026 Harindra Darmawan. Kode ini bebas dipakai, diubah, dan dijual kembali selama pemberitahuan hak ciptanya disertakan. Huruf dan pustaka pihak ketiga memakai lisensinya masing-masing, lihat [lisensi/BACA-DULU.md](lisensi/BACA-DULU.md).
