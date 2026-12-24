#!/usr/bin/env python3
"""Menyusun teks aplikasi iPhone dari teks aplikasi Android, supaya keduanya selalu sama.

Jalankan `python3 ios/teks.py` setelah mengubah strings.xml. `--periksa` hanya memeriksa.
"""
import pathlib
import re
import sys
import xml.etree.ElementTree as ET

DASAR = pathlib.Path(__file__).resolve().parent
ANDROID = DASAR.parent / 'android/app/src/main/res'
BAHASA = {'id': 'values', 'en': 'values-en', 'ms': 'values-ms', 'zh-Hans': 'values-zh'}

# Teks yang hanya ada di iPhone: kunci -> (id, en, ms, zh).
KHUSUS = {
    'cara_bayar': ('Cara bayar', 'Payment method', 'Cara bayaran', '付款方式'),
    'galat_sambung': ('Tidak tersambung ke server.', 'Not connected to the server.', 'Tidak bersambung ke pelayan.', '未连接到服务器。'),
    'galat_server': ('Server sedang bermasalah.', 'The server has a problem.', 'Pelayan sedang bermasalah.', '服务器出现问题。'),
    'galat_bukan': ('Alamat ini bukan server ERP Vibetool.', 'This address is not an ERP Vibetool server.', 'Alamat ini bukan pelayan ERP Vibetool.', '此地址不是 ERP Vibetool 服务器。'),
    'galat_tolak': ('Permintaan ditolak (%1$d).', 'Request refused (%1$d).', 'Permintaan ditolak (%1$d).', '请求被拒绝 (%1$d)。'),
    'galat_alamat': ('Alamat server tidak benar.', 'The server address is not valid.', 'Alamat pelayan tidak betul.', '服务器地址不正确。'),
    'galat_masuk': ('Masuk dulu.', 'Sign in first.', 'Log masuk dahulu.', '请先登录。'),
    'galat_pemilik': ('Masih ada penjualan akun lain yang belum terkirim di ponsel ini. Masuk dengan akun itu dulu.', 'This phone still holds unsent sales from another account. Sign in with that account first.', 'Masih ada jualan akaun lain yang belum dihantar pada telefon ini. Log masuk dengan akaun itu dahulu.', '此手机上仍有其他账户未发送的销售。请先用该账户登录。'),
    'galat_pindah': ('Kirim dulu penjualan yang tertunda sebelum pindah perusahaan.', 'Send the pending sales before switching company.', 'Hantar dahulu jualan yang tertunda sebelum bertukar syarikat.', '切换公司前请先发送待处理的销售。'),
    'galat_keluar': ('Masih ada penjualan yang belum terkirim. Sambungkan ke internet dulu.', 'Some sales are not sent yet. Connect to the internet first.', 'Masih ada jualan yang belum dihantar. Sambungkan ke internet dahulu.', '仍有未发送的销售。请先连接互联网。'),
    'galat_tutup': ('Masih ada penjualan yang belum terkirim.', 'Some sales are not sent yet.', 'Masih ada jualan yang belum dihantar.', '仍有未发送的销售。'),
    'galat_simpan': ('Penyimpanan ponsel penuh. Penjualan ini belum tercatat.', 'The phone storage is full. This sale is not recorded.', 'Storan telefon penuh. Jualan ini belum direkodkan.', '手机存储空间已满。此销售尚未记录。'),
    'tanpa_kamera': ('Kamera tidak bisa dipakai. Izinkan kamera di Pengaturan ponsel.', 'The camera is not available. Allow the camera in the phone settings.', 'Kamera tidak boleh digunakan. Benarkan kamera dalam Tetapan telefon.', '无法使用相机。请在手机设置中允许使用相机。'),
}
IZIN = {
    'NSCameraUsageDescription': ('Untuk memindai kode batang dan foto absen.', 'To scan barcodes and take attendance photos.', 'Untuk mengimbas kod bar dan foto kehadiran.', '用于扫描条形码和考勤拍照。'),
    'NSLocationWhenInUseUsageDescription': ('Untuk mencatat tempat Anda saat absen.', 'To record where you clock in and out.', 'Untuk merekod tempat anda semasa kehadiran.', '用于记录您打卡的地点。'),
}


def baca(folder):
    akar = ET.parse(ANDROID / folder / 'strings.xml').getroot()
    return {s.get('name'): (s.text or '').replace("\\'", "'").replace('\\"', '"').replace('\\n', '\n') for s in akar.findall('string') if not s.get('name').startswith('merek')}


def lolos(s):
    s = re.sub(r'%(\d+\$)?s', lambda m: f'%{m.group(1) or ""}@', s)
    s = re.sub(r'%(\d+\$)?d', lambda m: f'%{m.group(1) or ""}ld', s)
    return s.replace('\\', '\\\\').replace('"', '\\"').replace('\n', '\\n')


def isi(teks):
    return ''.join(f'"{k}" = "{lolos(v)}";\n' for k, v in sorted(teks.items()))


def main():
    beda = []
    for i, (bahasa, folder) in enumerate(BAHASA.items()):
        tujuan = DASAR / 'ERPVibetool' / f'{bahasa}.lproj'
        berkas = {'Localizable.strings': {**baca('values'), **baca(folder), **{k: v[i] for k, v in KHUSUS.items()}}, 'InfoPlist.strings': {k: v[i] for k, v in IZIN.items()}}
        for nama, teks in berkas.items():
            f = tujuan / nama
            baru = isi(teks)
            if f.exists() and f.read_text('utf-8') == baru:
                continue
            beda.append(f)
            if '--periksa' not in sys.argv:
                tujuan.mkdir(exist_ok=True)
                f.write_text(baru, 'utf-8')
    if beda and '--periksa' in sys.argv:
        sys.exit('Belum sama dengan teks Android: ' + ', '.join(str(b.relative_to(DASAR)) for b in beda))
    # Setiap kunci yang dipakai di kode harus ada teksnya.
    punya = {**baca('values'), **KHUSUS}
    for f in (DASAR / 'ERPVibetool').rglob('*.swift'):
        for k in re.findall(r'\bt\("([a-z_]+)"', f.read_text('utf-8')):
            if k not in punya:
                sys.exit(f'{f.name}: teks "{k}" tidak ada')


main()
