#!/usr/bin/env python3
"""Perantara untuk uji: meneruskan ke server contoh, dan bisa pura-pura putus.

GET /__normal  teruskan seperti biasa
GET /__putus   tutup setiap sambungan tanpa jawaban
GET /__telan   teruskan penjualan ke server, tetapi buang jawabannya
"""
import http.client
import sys
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

TUJUAN = ('127.0.0.1', 8000)
keadaan = 'normal'


class Perantara(BaseHTTPRequestHandler):
    def layani(self):
        global keadaan
        if self.path.startswith('/__'):
            keadaan = self.path[3:]
            self.jawab(200, [], b'ok')
            return
        isi = self.rfile.read(int(self.headers.get('Content-Length') or 0))
        self.close_connection = True
        if keadaan == 'putus':
            return
        c = http.client.HTTPConnection(*TUJUAN, timeout=60)
        c.request(self.command, self.path, isi, {k: v for k, v in self.headers.items() if k.lower() not in ('connection', 'accept-encoding')})
        r = c.getresponse()
        data = r.read()
        if keadaan == 'telan' and self.path.endswith('/kasir/jual'):
            return
        self.jawab(r.status, [(k, v) for k, v in r.getheaders() if k.lower() not in ('connection', 'content-length', 'transfer-encoding', 'date', 'server')], data)

    def jawab(self, kode, kepala, data):
        self.send_response(kode)
        for k, v in kepala:
            self.send_header(k, v)
        self.send_header('Content-Length', str(len(data)))
        self.send_header('Connection', 'close')
        self.end_headers()
        self.wfile.write(data)

    do_GET = do_POST = layani

    def log_message(self, f, *a):
        sys.stderr.write(f'[{keadaan}] {f % a}\n')


ThreadingHTTPServer(('127.0.0.1', 8001), Perantara).serve_forever()
