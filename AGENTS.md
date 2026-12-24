# ERP Vibetool

ERP multi perusahaan berbahasa Indonesia. Laravel 13, Filament 5, Livewire 4, Tailwind 4. Harus tetap jalan di SQLite, MySQL, dan PostgreSQL, dan di hosting bersama tanpa Node.

## Aturan

- Merek persis: `Dibuat Oleh : Harindra Darmawan. Powered By Vibetool.Id`, dengan "Vibetool.Id" menaut ke https://vibetool.id. Letaknya di `resources/views/bagian/merek.blade.php`.
- Teks layar berbahasa Indonesia, singkat, tanpa istilah teknis.
- Angka uang dan stok hanya berubah lewat kelas di `app/Services`. Jangan menulis jurnal, saldo stok, atau status dokumen langsung dari layar.
- Pelanggaran aturan bisnis dilempar sebagai `App\Exceptions\BizException`; `App\Erp\Act` mengubahnya menjadi pemberitahuan.
- Setelah mengubah `resources/css` atau kelas Tailwind di tampilan, jalankan `npm run build` dan commit `public/build`.

## Letak kode

- `app/Support/Tenant.php`: perusahaan aktif. Model turunan `BaseModel` otomatis disaring per perusahaan. Di perintah, job, dan halaman publik, panggil `Tenant::set()` atau `Tenant::run()` dulu.
- `app/Support/Perm.php`: hak akses `{modul}.{aksi}`.
- `config/erp.php`: jenis dokumen, alurnya, penomoran, status.
- `app/Services/DocumentService.php`: semua dokumen jual dan beli (`create`, `submit`, `convert`, `cancel`). `Ledger` untuk jurnal, `StockService` untuk stok dan HPP, `PaymentService` untuk pembayaran.
- `app/Erp`: kerangka layar. `ErpResource` + `F` membuat formulir, tabel, dan rincian dari satu daftar kolom; `DocumentResource` untuk dokumen; `ReportPage` untuk laporan (layar, Excel, CSV, PDF).
- `app/Filament`: layar per modul. Menu disusun di `app/Providers/Filament/AppPanelProvider.php`.
- `app/Http/Controllers`: `PublikController` (portal, toko, tiket, tanda tangan), `CetakController`, `ApiController`.
- `app/Console/Commands`: `erp:pasang` dan `erp:harian`.

## Tes

`php artisan test`. `HalamanTest` membuka semua layar untuk tiap peran, `FiturTest` menjalankan alur lewat layar, API, dan halaman publik, sisanya memeriksa hitungan. Layar baru ikut diuji tanpa menulis tes baru. Foto layar di `docs/gambar` diperbarui CI bila pesan commit memuat `[foto]`.

## Riset

`docs/riset/susun.py` menyusun tabel perbandingan dari JSON di folder yang sama. Bila status fitur berubah, ubah `status.json` lalu jalankan ulang.
