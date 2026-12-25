# ERP Vibetool

ERP multi perusahaan berbahasa Indonesia. Laravel 13, Filament 5, Livewire 4, Tailwind 4. Harus tetap jalan di SQLite, MySQL, dan PostgreSQL, dan di hosting bersama tanpa Node.

## Aturan

- Merek persis: `Dibuat Oleh : Harindra Darmawan. Powered By Vibetool.Id`, dengan "Vibetool.Id" menaut ke https://vibetool.id. Letaknya di `resources/views/bagian/merek.blade.php`.
- Teks layar berbahasa Indonesia, singkat, tanpa istilah teknis.
- Angka uang dan stok hanya berubah lewat kelas di `app/Services`. Jangan menulis jurnal, saldo stok, atau status dokumen langsung dari layar.
- Pelanggaran aturan bisnis dilempar sebagai `App\Exceptions\BizException`; `App\Erp\Act` mengubahnya menjadi pemberitahuan.
- Semua teks layar perlu terjemahan di `lang/kamus/en.json`, `ms.json`, dan `zh_CN.json`, dengan kunci yang sama. Tulis layarnya dalam bahasa Indonesia seperti biasa; `App\Support\Kamus` menggantinya saat halaman dikirim, dan `BahasaTest` menyebutkan yang belum ada.
- Setelah mengubah `resources/css` atau kelas Tailwind di tampilan, jalankan `npm run build` dan commit `public/build`.

## Letak kode

- `app/Support/Tenant.php`: perusahaan aktif. Model turunan `BaseModel` otomatis disaring per perusahaan. Di perintah, job, dan halaman publik, panggil `Tenant::set()` atau `Tenant::run()` dulu.
- `app/Support/Perm.php`: hak akses `{modul}.{aksi}`.
- `config/erp.php`: jenis dokumen, alurnya, penomoran, status.
- `app/Services/DocumentService.php`: semua dokumen jual dan beli (`create`, `submit`, `convert`, `cancel`). `Ledger` untuk jurnal, `StockService` untuk stok dan HPP, `PaymentService` untuk pembayaran.
- `app/Erp`: kerangka layar. `ErpResource` + `F` membuat formulir, tabel, dan rincian dari satu daftar kolom; `DocumentResource` untuk dokumen; `ReportPage` untuk laporan (layar, Excel, CSV, PDF).
- `app/Filament`: layar per modul. Menu disusun di `app/Providers/Filament/AppPanelProvider.php`.
- `app/Http/Controllers`: `PublikController` (portal, toko, tiket, tanda tangan), `CetakController`, `ApiController`, `PonselController` (aplikasi Android dan kasir luring).
- `app/Support/Pdf.php`: semua PDF, termasuk segel digital.
- Sambungan luar: `MarketplaceService` dan `app/Services/Marketplace`, `MekariService` (Klikpajak, Mekari Sign), `CoretaxService`, `SsoService`, `DeviceService` (mesin absensi).
- Fitur khas: `RestaurantService`, `ConsignmentService`, `DropshipService`, `DisassemblyService`, `CourierService`, `RouteService`, `ConfiguratorService`, `ApsService`, `IotService`, `RfidService`, `WeighService`, `BankSnapService`, `PaymentBatchService`, `BookService`, `RevenueService`, `CustomsService`, `CarbonService`, `SafetyService`, `InboxService`, `MailboxService`, `AgentService`, `SamlService`, `StudioService` (dengan `app/Erp/StudioForm`), `LanguageService`.
- Agen AI dan pembayaran massal tidak pernah langsung berlaku: agen hanya mengusulkan dan membuat draf, pembayaran perlu disetujui dulu. Jangan ubah itu.
- `public/kasir`: kasir luring tanpa kerangka kerja. `android/`: aplikasi Android (Kotlin, Compose). `ios/`: aplikasi iPhone (SwiftUI); teksnya disusun dari Android dengan `python3 ios/teks.py`.
- `app/Console/Commands`: `erp:pasang`, `erp:harian`, dan `erp:sinkron`.

## Tes

`php artisan test`. `HalamanTest` membuka semua layar untuk tiap peran, `FiturTest` menjalankan alur lewat layar, API, dan halaman publik, sisanya memeriksa hitungan. Layar baru ikut diuji tanpa menulis tes baru. Foto layar di `docs/gambar` diperbarui CI bila pesan commit memuat `[foto]`, dan foto Android bila memuat `[apk]`. `tests/layar` dijalankan di browser dan `tests/luar` dengan Keycloak dan Mailpit, keduanya di CI. Aplikasi Android dan iPhone juga dibangun dan diuji di CI; foto iPhone diperbarui bila pesan commit memuat `[ios]`.

## Riset

`docs/riset/susun.py` menyusun tabel perbandingan dari JSON di folder yang sama. Bila status fitur berubah, ubah `status.json` (`menunggu`, `khas`, `unggul`) lalu jalankan ulang.

## Rilis

Tulis catatan di `docs/rilis/vVERSI.md`, samakan `versionName` Android, lalu jalankan alur **Rilis** di GitHub Actions. Alur itu membuat zip web dan APK uji, memasang keduanya, dan hanya menerbitkan bila `terbit` dicentang. Petunjuk pasang di dalam zip berasal dari `docs/rilis/PASANG.md`.
