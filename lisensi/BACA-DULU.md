# Lisensi karya pihak ketiga

Kode ERP Vibetool berlisensi MIT, lihat berkas `LICENSE`. Karya pihak ketiga di bawah ini tetap memakai lisensinya masing-masing.

| Karya | Dipakai di | Lisensi |
|---|---|---|
| Huruf Plus Jakarta Sans | `public/build/assets` | SIL OFL 1.1, `Plus-Jakarta-Sans-OFL.txt` |
| Huruf Inter | `public/fonts/filament`, dipasang oleh Filament | SIL OFL 1.1, `Inter-OFL.txt` |
| dompdf, php-font-lib, php-svg-lib | `vendor/dompdf`, tidak diubah | LGPL, teksnya di folder masing-masing |
| Pustaka PHP lain | `vendor` | MIT, BSD-3-Clause, atau Apache 2.0, teksnya di folder masing-masing |
| Filament | `vendor/filament` | MIT, https://github.com/filamentphp/filament |
| OpenTelemetry PHP | `vendor/open-telemetry` | Apache 2.0, `Apache-2.0.txt` |
| Gradle Wrapper | `android/gradlew`, `android/gradle/wrapper` | Apache 2.0, `Apache-2.0.txt` |
| AndroidX, Jetpack Compose, Kotlin, ZXing, ZXing Android Embedded | aplikasi Android | Apache 2.0, `Apache-2.0.txt` |

Pustaka yang menawarkan beberapa lisensi, seperti `nette/utils`, dipakai dengan pilihan BSD-3-Clause.

Bila Anda mengubah pustaka LGPL di atas lalu membagikannya, perubahan pada pustaka itu tetap harus berlisensi LGPL. Kode ERP-nya sendiri tetap MIT.

`composer licenses` menampilkan lisensi semua pustaka PHP.
