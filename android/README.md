# Aplikasi Android

Kotlin, Jetpack Compose, Room, WorkManager. Isinya kasir yang tetap jalan tanpa internet, absen dengan lokasi dan foto, cuti, persetujuan, dan cek stok. Paketnya `com.jodmdia.erp`.

## Bangun

Aplikasinya memakai bahasa ponsel: Indonesia atau Inggris.

Buka folder ini di Android Studio, atau jalankan `./gradlew assembleDebug` (perlu JDK 17 dan Android SDK 35). Versi uji boleh memakai server lokal `http://10.0.2.2:8000`; versi rilis hanya menerima `https`.

APK uji juga dibuat otomatis: buka tab **Actions > Android** di GitHub, pilih jalan terakhir, lalu unduh `aplikasi-android` di bagian Artifacts. Di layar masuk, isi alamat server Anda.

## Rilis ke Google Play

1. Buat kunci sekali saja dan simpan baik-baik: `keytool -genkey -v -keystore kunci.jks -keyalg RSA -keysize 2048 -validity 10000 -alias erp`.
2. Tulis `kunci.properties` di folder ini: `berkas=kunci.jks`, `sandi=...`, `alias=erp`. Keduanya sudah dikecualikan dari git.
3. `./gradlew bundleRelease`, lalu unggah `app/build/outputs/bundle/release/app-release.aab`.

## Uji

`./gradlew testDebugUnitTest` untuk hitungan. `AplikasiTest` berjalan di emulator dengan server contoh di komputer yang sama; urutannya ada di `.github/workflows/android.yml`.
