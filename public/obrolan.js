/* Tombol obrolan untuk situs perusahaan. Pasang: <script src=".../obrolan.js" data-perusahaan="slug" async></script> */
(() => {
    const s = document.currentScript;
    if (!s || !s.dataset.perusahaan) return;
    const asal = new URL('.', s.src).href, b = document.createElement('button');
    b.type = 'button';
    b.textContent = s.dataset.teks || 'Obrolan';
    b.setAttribute('aria-expanded', 'false');
    b.style.cssText = 'position:fixed;right:16px;bottom:16px;z-index:2147483000;padding:12px 18px;border:0;border-radius:999px;background:#0f766e;color:#fff;font:600 15px system-ui,sans-serif;cursor:pointer;box-shadow:0 4px 14px rgba(0,0,0,.25)';
    let f = null;
    b.addEventListener('click', () => {
        if (!f) {
            f = document.createElement('iframe');
            f.src = asal + 'chat/' + encodeURIComponent(s.dataset.perusahaan);
            f.title = b.textContent;
            f.style.cssText = 'position:fixed;right:16px;bottom:72px;z-index:2147483000;width:min(360px,calc(100vw - 32px));height:min(520px,calc(100vh - 100px));border:0;border-radius:14px;background:#fff;box-shadow:0 8px 30px rgba(0,0,0,.3);display:none';
            document.body.append(f);
        }
        const buka = f.style.display === 'none';
        f.style.display = buka ? 'block' : 'none';
        b.setAttribute('aria-expanded', String(buka));
    });
    document.body.append(b);
})();
