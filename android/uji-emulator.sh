#!/usr/bin/env bash
# Memasang aplikasi dan tesnya di emulator yang sudah menyala, lalu mengambil foto layarnya.
set -euo pipefail
adb install -r -g android/app/build/outputs/apk/debug/app-debug.apk
adb install -r -g android/app/build/outputs/apk/androidTest/debug/app-debug-androidTest.apk
adb shell settings put secure immersive_mode_confirmations confirmed
hasil=$(adb shell am instrument -w com.jodmdia.erp.uji.test/androidx.test.runner.AndroidJUnitRunner | tee /dev/stderr)
mkdir -p foto-android
adb pull /sdcard/Android/data/com.jodmdia.erp.uji/files/. foto-android/ || true
if ! grep -q '^OK (' <<< "$hasil"; then
    adb logcat -d -t 400 '*:E' | tail -80
    tail -20 server.log
    exit 1
fi
