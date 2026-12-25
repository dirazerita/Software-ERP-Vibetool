# Memasang ERP Vibetool

**Dibuat Oleh : Harindra Darmawan. Powered By [Vibetool.Id](https://vibetool.id)**

Paket ini sudah berisi semua pustaka PHP dan berkas tampilan, jadi server tidak perlu Composer atau Node.js.

## Yang diperlukan

- PHP 8.3 atau lebih baru dengan ekstensi `intl`, `gd`, `zip`, `mbstring`, `curl`, `xml`, dan `pdo_mysql` (atau `pdo_pgsql`, `pdo_sqlite`).
- MySQL 8 atau PostgreSQL. SQLite cukup untuk mencoba.
- Akses terminal atau SSH, dan cron.

## Mencoba di komputer sendiri

Buka terminal di folder ini, lalu jalankan:

```sh
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed --force
php artisan serve
```

Ubah `ERP_DEMO=false` menjadi `ERP_DEMO=true` di `.env` supaya tombol akun contoh muncul di halaman masuk, lalu buka <http://localhost:8000>. Akun contoh pemilik: `pemilik@demo.test`, kata sandi `demo12345`.

## Memasang untuk dipakai sungguhan

1. Unggah isi folder ini ke server, di luar folder publik. Arahkan domain ke folder `public` di dalamnya. Folder lain tidak boleh bisa dibuka dari internet.
2. Salin `.env.example` menjadi `.env`. Isi `APP_URL` dengan alamat `https://` Anda, bagian `DB_`, dan bagian `MAIL_`. Biarkan `ERP_DEMO=false`.
3. Jalankan:

   ```sh
   php artisan key:generate
   php artisan erp:pasang
   php artisan optimize
   ```

   `erp:pasang` menanyakan nama, email, kata sandi, dan nama perusahaan. Jangan jalankan `--seed`, karena itu mengisi data contoh.
4. Pastikan folder `storage` dan `bootstrap/cache` bisa ditulis oleh server web.
5. Pasang satu cron, tiap menit:

   ```sh
   * * * * * cd /lokasi/aplikasi && php artisan schedule:run >> /dev/null 2>&1
   ```

6. Simpan cadangan database dan folder `storage/app` setiap hari, dan simpan `APP_KEY` di tempat aman. Tanpa kunci itu data rahasia yang dienkripsi tidak bisa dibuka lagi.

## Memperbarui

Buat cadangan dulu. Timpa isi folder dengan paket baru, tetapi pertahankan `.env`, folder `storage`, dan berkas `database/database.sqlite` bila memakai SQLite. Lalu jalankan `php artisan migrate --force` dan `php artisan optimize`.

## Sebelum dipakai sungguhan

- Aplikasi ini baru diuji dengan data contoh. Coba dulu dengan data Anda sendiri di samping pencatatan yang sekarang.
- Minta akuntan memeriksa daftar akun, tarif pajak, BPJS, PPh 21, dan pengaturan standar akuntansi.
- Sambungan ke bank, pajak, marketplace, WhatsApp, pembayaran, dan AI memerlukan akun Anda sendiri. Daftarnya ada di [docs/akun-yang-diperlukan.md](docs/akun-yang-diperlukan.md).
