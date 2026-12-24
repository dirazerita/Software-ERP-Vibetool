# Akun yang diperlukan

Fitur di bawah sudah dibangun dan diuji dengan layanan tiruan. Untuk dipakai sungguhan, tiap fitur perlu akun resmi atas nama perusahaan. Kuncinya diisi di **Pengaturan > Perusahaan > Integrasi**, kecuali disebut lain. Persyaratan dan biaya mengikuti tiap penyedia, jadi periksa di situsnya sebelum mendaftar.

| Fitur | Yang didaftarkan | Yang diisi di aplikasi |
|---|---|---|
| Pembayaran online | Akun Midtrans atau Xendit | Kunci server, dan alamat webhook yang tampil di Pengaturan didaftarkan di dasbor mereka |
| Shopee | Aplikasi di Shopee Open Platform (perlu verifikasi dan alamat IP server yang tetap) | Partner ID dan Partner Key, lalu hubungkan toko di Penjualan > Toko marketplace |
| Tokopedia & Shop | Aplikasi di TikTok Shop Partner Center | App Key, App Secret, Service ID |
| Lazada | Aplikasi di Lazada Open Platform. Izinnya harus diperbarui berkala | App Key dan App Secret |
| Mutasi bank otomatis | Akun Moota. Moota memakai akses internet banking yang Anda daftarkan di sana, jadi pertimbangkan dulu. Tanpa Moota, impor CSV/MT940 tetap jalan | Token API dan secret webhook |
| e-Faktur langsung ke DJP | Akun Mekari Klikpajak dengan akses API. Coba dulu dengan kunci sandbox | Client ID dan Client secret |
| Tanda tangan tersertifikasi dan e-Meterai | Akun Mekari Sign dengan akses API dan kuota e-Meterai. Penanda tangan melewati verifikasi identitas | Memakai kunci Mekari yang sama |
| Segel digital PDF | Sertifikat elektronik perusahaan (.p12) dari penyelenggara sertifikat. Opsional | Berkas .p12 dan kata sandinya |
| WhatsApp | Fonnte, atau WhatsApp Cloud API milik Meta dengan satu template yang disetujui | Token, dan untuk Cloud API juga Phone number ID serta nama template |
| Asisten AI | Kunci API Claude | Kunci API |
| Email | Akun SMTP, biasanya dari hosting | Bagian `MAIL_` di `.env` |
| Masuk dengan Google atau Microsoft | Client ID OAuth di Google Cloud atau Microsoft Entra | Bagian `SSO_` di `.env` |
| Aplikasi Android di Google Play | Akun Google Play dan kunci penanda tangan | Lihat [android/README.md](../android/README.md) |

## Yang perlu dicoba sekali dengan data asli

- Impor tiap berkas XML ke Coretax: faktur, retur, BPPU, BP21, BPMP, dan BPA1. Bentuk BPA1 paling belum pasti.
- Mesin sidik jari: daftarkan nomor serinya di SDM > Mesin absensi, lalu arahkan mesinnya ke alamat server. Hanya untuk mesin yang mendukung ADMS; mesin lain memakai berkas dari USB.
