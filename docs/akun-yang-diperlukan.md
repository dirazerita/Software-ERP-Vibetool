# Akun yang diperlukan

Fitur di bawah sudah dibangun dan diuji dengan layanan tiruan. Untuk dipakai sungguhan, tiap fitur perlu akun resmi atas nama perusahaan. Kuncinya diisi di **Pengaturan > Perusahaan > Integrasi**, kecuali disebut lain. Persyaratan dan biaya mengikuti tiap penyedia, jadi periksa di situsnya sebelum mendaftar.

| Fitur | Yang didaftarkan | Yang diisi di aplikasi |
|---|---|---|
| Pembayaran online | Akun Midtrans atau Xendit | Kunci server, dan alamat webhook yang tampil di Pengaturan didaftarkan di dasbor mereka |
| Shopee | Aplikasi di Shopee Open Platform (perlu verifikasi dan alamat IP server yang tetap) | Partner ID dan Partner Key, lalu hubungkan toko di Penjualan > Toko marketplace |
| Tokopedia & Shop | Aplikasi di TikTok Shop Partner Center | App Key, App Secret, Service ID |
| Lazada | Aplikasi di Lazada Open Platform. Izinnya harus diperbarui berkala | App Key dan App Secret |
| Blibli | Client ID dan Client Key dari Blibli untuk integrasi penjual, lalu API Seller Key yang dibuat penjual di Seller Center | Kunci di Pengaturan, lalu isi Seller Key di Penjualan > Toko marketplace |
| Chat marketplace di kotak masuk | Izin chat pada aplikasi TikTok Shop dan Lazada Anda. Shopee belum bisa: dokumentasi chat-nya hanya dibuka untuk mitra tertentu | Memakai kunci marketplace yang sama |
| API bank dan pembayaran massal | Perjanjian API SNAP dengan bank Anda (BCA, BRI, BNI, Mandiri, atau bank lain). Bank meminta uji coba dulu sebelum memberi kunci produksi, dan biasanya mendaftarkan alamat IP server | Client ID, Client Secret, kunci privat, dan alamat layanan di sambungan bank pada menu Pembayaran massal. Tanpa API, pembayaran massal bisa memakai berkas |
| Mutasi bank otomatis | Akun Moota. Moota memakai akses internet banking yang Anda daftarkan di sana, jadi pertimbangkan dulu. Tanpa Moota, impor CSV/MT940 tetap jalan | Token API dan secret webhook |
| e-Faktur langsung ke DJP | Akun Mekari Klikpajak dengan akses API. Coba dulu dengan kunci sandbox | Client ID dan Client secret |
| Tanda tangan tersertifikasi dan e-Meterai | Akun Mekari Sign dengan akses API dan kuota e-Meterai. Penanda tangan melewati verifikasi identitas | Memakai kunci Mekari yang sama |
| Segel digital PDF | Sertifikat elektronik perusahaan (.p12) dari penyelenggara sertifikat. Opsional | Berkas .p12 dan kata sandinya |
| WhatsApp | Fonnte, atau WhatsApp Cloud API milik Meta dengan satu template yang disetujui | Token, dan untuk Cloud API juga Phone number ID serta nama template |
| Pesan WhatsApp masuk ke kotak masuk | Alamat webhook di Pengaturan didaftarkan di Fonnte atau Meta. Untuk Cloud API perlu App Secret | App Secret di Pengaturan |
| Email masuk ke kotak masuk | Kotak surat dengan IMAP dan kata sandi khusus aplikasi | Server, alamat, dan kata sandi aplikasi |
| Tarif dan pelacakan kurir | Akun Biteship atau RajaOngkir (Komerce). Tanpa itu, tarif buatan sendiri tetap jalan | Kunci API |
| Asisten dan agen AI | Kunci API Claude. Biayanya mengikuti pemakaian; batas harian bisa diatur | Kunci API |
| Email | Akun SMTP, biasanya dari hosting | Bagian `MAIL_` di `.env` |
| Masuk dengan Google atau Microsoft | Client ID OAuth di Google Cloud atau Microsoft Entra | Bagian `SSO_` di `.env` |
| Masuk dengan SAML | Aplikasi SAML di penyedia akun kantor Anda, misalnya Entra ID atau Okta. Daftarkan alamat `/masuk/saml/metadata` | Bagian `SSO_SAML_` di `.env` |
| Aplikasi iPhone di App Store | Akun Apple Developer (berbayar tahunan) dan sebuah Mac dengan Xcode | Lihat [ios/README.md](../ios/README.md) |
| Aplikasi Android di Google Play | Akun Google Play dan kunci penanda tangan | Lihat [android/README.md](../android/README.md) |

## Yang perlu dicoba sekali dengan data asli

- Impor tiap berkas XML ke Coretax: faktur, retur, BPPU, BP21, BPMP, dan BPA1. Bentuk BPA1 paling belum pasti.
- Mesin sidik jari: daftarkan nomor serinya di SDM > Mesin absensi, lalu arahkan mesinnya ke alamat server. Hanya untuk mesin yang mendukung ADMS; mesin lain memakai berkas dari USB.
- Mesin, sensor, pembaca RFID, dan timbangan: daftarkan di Manufaktur > Alat tersambung, lalu ikuti [docs/alat.md](alat.md). Yang diuji baru data tiruan, jadi coba satu alat dulu.
- Kawasan berikat: tunjukkan laporan IT Inventory ke kantor Bea Cukai Anda sebelum dipakai resmi. Pengiriman ke CEISA belum tersambung karena perlu akun dan izin dari Bea Cukai.
- Aplikasi iPhone: kamera, pemindai kode batang, dan GPS di iPhone sungguhan.
- Agen AI: beri beberapa faktur asli dan bandingkan usulannya dengan aslinya sebelum diandalkan.
