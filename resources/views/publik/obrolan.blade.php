@php($t = \App\Support\Tenant::get())
<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Obrolan - {{ $t->name }}</title><meta name="robots" content="noindex">@vite('resources/css/app.css')</head>
<body class="obrol-situs"><header><b>{{ $t->name }}</b><small>Kami balas secepatnya di jam kerja.</small></header>
<main id="isi" class="erp-pesan" role="log" aria-live="polite"><article><p>{{ \App\Support\Tenant::setting('inbox.site.greeting') ?: 'Halo, ada yang bisa kami bantu?' }}</p></article></main>
<p id="galat" class="erp-buruk erp-kecil" role="alert" hidden>Pesan belum terkirim. Periksa sambungan Anda, lalu coba lagi.</p>
<form id="kirim"><div id="siapa"><input class="erp-input" name="nama" maxlength="80" placeholder="Nama" aria-label="Nama" autocomplete="name"><input class="erp-input" name="kontak" maxlength="120" placeholder="Email atau WhatsApp" aria-label="Email atau WhatsApp"></div><div class="obrol-tulis"><textarea class="erp-input" name="teks" rows="2" maxlength="2000" required placeholder="Tulis pesan" aria-label="Pesan"></textarea><button class="erp-tombol utama">Kirim</button></div></form>
<footer>@include('bagian.merek')</footer>
<script>
(() => {
    const alamat = @json(route('chat', $slug, false)), isi = document.getElementById('isi'), form = document.getElementById('kirim'), galat = document.getElementById('galat');
    const nama = 'obrolan-{{ $slug }}';
    let kunci = null, akhir = 0, jeda = 4000;
    try { kunci = localStorage.getItem(nama); } catch (e) {}
    if (!kunci) {
        kunci = Array.from(crypto.getRandomValues(new Uint8Array(24)), b => b.toString(16).padStart(2, '0')).join('');
        try { localStorage.setItem(nama, kunci); } catch (e) {}
    }
    const muat = async () => {
        if (document.hidden) return;
        const r = await fetch(alamat + '/pesan?' + new URLSearchParams({ kunci, sejak: akhir }));
        if (!r.ok) return;
        for (const m of await r.json()) {
            if (m.id <= akhir) continue;
            const a = document.createElement('article'), p = document.createElement('p'), f = document.createElement('footer');
            a.className = m.saya ? 'saya' : ''; p.textContent = m.teks; f.textContent = m.jam; a.append(p, f); isi.append(a); akhir = m.id;
            m.saya && document.getElementById('siapa').setAttribute('hidden', '');
            isi.scrollTop = isi.scrollHeight;
        }
    };
    form.addEventListener('submit', async e => {
        e.preventDefault();
        const d = new FormData(form), tombol = form.querySelector('button');
        d.append('kunci', kunci); tombol.disabled = true; galat.hidden = true;
        try {
            const r = await fetch(alamat + '/kirim', { method: 'POST', body: d, headers: { Accept: 'application/json' } });
            if (!r.ok) throw 0;
            form.teks.value = ''; await muat();
        } catch (x) { galat.hidden = false; }
        tombol.disabled = false; form.teks.focus();
    });
    form.teks.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); form.requestSubmit(); } });
    muat().catch(() => {}); setInterval(() => muat().catch(() => {}), jeda);
})();
</script></body></html>
