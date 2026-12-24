#!/usr/bin/env bash
# Memasang aplikasi dan tesnya di emulator yang sudah menyala, lalu mengambil foto layarnya.
set -euo pipefail
adb install -r -g android/app/build/outputs/apk/debug/app-debug.apk
adb install -r -g android/app/build/outputs/apk/androidTest/debug/app-debug-androidTest.apk
adb shell cmd locale set-app-locales com.jodmdia.erp.uji --locales id-ID
adb shell settings put secure immersive_mode_confirmations confirmed
adb shell am instrument -w com.jodmdia.erp.uji.test/androidx.test.runner.AndroidJUnitRunner > hasil.txt || true
cat hasil.txt
mkdir -p foto-android
adb pull /sdcard/Android/data/com.jodmdia.erp.uji/files/. foto-android/ || true
if ! grep -q '^OK (' hasil.txt; then
    adb logcat -d -t 400 '*:E' | tail -80
    tail -20 server.log
    exit 1
fi
