# Aplikasi iPhone

SwiftUI, iOS 17 ke atas, iPhone dan iPad, tanpa pustaka luar. Isinya sama dengan aplikasi Android: kasir yang tetap jalan tanpa internet, absen dengan lokasi dan foto, cuti, persetujuan, dan cek stok. Bahasanya mengikuti ponsel: Indonesia, Inggris, Melayu, atau Mandarin. Paketnya `com.jodmdia.erp`.

<img src="../docs/gambar/i-beranda.jpg" width="180" alt="Beranda"> <img src="../docs/gambar/i-kasir.jpg" width="180" alt="Kasir"> <img src="../docs/gambar/i-luring.jpg" width="180" alt="Penjualan tersimpan tanpa internet"> <img src="../docs/gambar/i-persetujuan.jpg" width="180" alt="Persetujuan">

## Bangun

Buka `ERPVibetool.xcodeproj` di Xcode 16 atau yang lebih baru di Mac, pilih simulator, lalu tekan Run. Versi uji boleh memakai server lokal `http://127.0.0.1:8000`; versi rilis hanya menerima `https`.

Teksnya berasal dari `strings.xml` aplikasi Android. Setelah mengubahnya, jalankan `python3 ios/teks.py`.

## Kirim ke App Store

Perlu akun Apple Developer (berbayar tahunan) atas nama Anda atau perusahaan, dan sebuah Mac.

1. Di App Store Connect, buat aplikasi baru dengan Bundle ID `com.jodmdia.erp`.
2. Di Xcode, buka target **ERPVibetool > Signing & Capabilities**, lalu pilih Team Anda.
3. **Product > Archive**, lalu **Distribute App > App Store Connect**.
4. Isi keterangan toko, foto layar, alamat kebijakan privasi, dan akun contoh untuk peninjau Apple. Server contohnya harus bisa dibuka dari internet.

## Uji

- `ERPVibetoolTests`: hitungan, bahasa, dan antrean penjualan dengan jawaban server yang diatur.
- `ERPVibetoolUITests`: aplikasi di simulator dengan server contoh sungguhan. `perantara.py` memutus jaringan dan membuang jawaban server untuk memastikan tidak ada penjualan yang hilang atau tercatat dua kali.

Keduanya berjalan di GitHub Actions; urutannya ada di `.github/workflows/ios.yml`. Kamera, pemindai kode batang, dan GPS perlu dicoba di iPhone sungguhan karena simulator tidak punya kamera.
