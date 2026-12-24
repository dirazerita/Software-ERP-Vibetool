// Menyimpan kerangka kasir supaya bisa dibuka tanpa internet. Data API tidak pernah disimpan di sini.
const NAMA = 'kasir-2';
const BERKAS = ['index.html', 'bahasa.js', 'kasir.js', 'kasir.css', 'manifest.webmanifest', '../ikon/ikon.svg', '../ikon/ikon-192.png'];
self.addEventListener('install', (e) => e.waitUntil(caches.open(NAMA).then((c) => c.addAll(BERKAS)).then(() => self.skipWaiting())));
self.addEventListener('activate', (e) => e.waitUntil(caches.keys().then((k) => Promise.all(k.filter((n) => n.startsWith('kasir-') && n !== NAMA).map((n) => caches.delete(n)))).then(() => self.clients.claim())));
self.addEventListener('fetch', (e) => {
    const u = new URL(e.request.url);
    if (e.request.method !== 'GET' || u.origin !== location.origin || u.pathname.includes('/api/')) return;
    // Versi terbaru bila tersambung, simpanan bila tidak.
    e.respondWith(fetch(e.request).then((r) => {
        if (r.ok) { const salin = r.clone(); caches.open(NAMA).then((c) => c.put(e.request, salin)); }
        return r;
    }).catch(() => caches.match(e.request, { ignoreSearch: true }).then((r) => r || caches.match('index.html'))));
});
