// Layar kasir ditulis dalam bahasa Indonesia. Bila bahasa Inggris dipilih, teks yang tampil diganti di sini.
(() => {
    const EN = {
        'Kasir luring': 'Offline POS', 'Kasir': 'POS', 'Tidak tersambung ke server.': 'Not connected to the server.', 'Server sedang bermasalah.': 'The server is having a problem.', 'Permintaan ditolak.': 'The request was rejected.',
        'Tersambung': 'Online', 'Luring': 'Offline', 'Masuk ke kasir': 'Sign in to the POS', 'Kata sandi': 'Password', 'Kode autentikator': 'Authenticator code', 'Masuk': 'Sign in',
        'Masuk pertama kali perlu internet. Setelah itu kasir tetap bisa dipakai tanpa internet.': 'The first sign-in needs internet. After that the POS keeps working without it.',
        'Menyiapkan kasir': 'Preparing the POS', 'Barang dan harga sedang disimpan ke perangkat ini.': 'Items and prices are being saved to this device.', 'Coba lagi': 'Try again',
        'Buka shift': 'Open shift', 'Mesin kasir': 'Register', 'Uang tunai di laci (Rp)': 'Cash in drawer (Rp)', 'Mulai berjualan': 'Start selling', 'Membuka dan menutup shift perlu internet.': 'Opening and closing a shift needs internet.',
        'Pindai kode batang atau ketik nama barang': 'Scan a barcode or type an item name', 'Cari barang': 'Search items', 'Pelanggan': 'Customer', 'Pelanggan umum': 'Walk-in customer', 'Perbarui harga': 'Update prices', 'Tutup shift': 'Close shift', 'Keluar': 'Sign out',
        'Barang tidak ditemukan.': 'Item not found.', 'Diskon %': 'Discount %', 'Nomor lot atau seri': 'Lot or serial number', 'Pajak': 'Tax', 'Bayar': 'Pay', 'Keranjang kosong.': 'The cart is empty.', 'Tutup': 'Close',
        'Tagihan': 'Amount due', 'Cara bayar': 'Payment method', 'Uang diterima': 'Cash received', 'Kembalian': 'Change', 'Selesaikan': 'Complete', 'Kembali ke keranjang': 'Back to cart',
        'Pilih pelanggan dulu untuk bayar nanti.': 'Choose a customer first to pay later.', 'Uang yang diterima masih kurang.': 'The money received is not enough.', 'Pembayaran non-tunai harus sama dengan tagihan.': 'Non-cash payment must equal the amount due.',
        'Potongan': 'Discount', 'Tersimpan di perangkat ini. Terkirim sendiri saat tersambung.': 'Saved on this device. It is sent automatically once online.', 'Cetak': 'Print', 'Belum terkirim': 'Not sent yet', 'Menunggu tersambung': 'Waiting for a connection',
        'Semua penjualan sudah terkirim.': 'All sales have been sent.', 'Kirim sekarang': 'Send now', 'Seharusnya di laci': 'Expected in drawer', 'Uang tunai dihitung': 'Cash counted', 'Batal': 'Cancel',
        'Tunai': 'Cash', 'Transfer bank': 'Bank transfer', 'Kartu': 'Card', 'Bon (bayar nanti)': 'On account (pay later)', 'Terima kasih atas kunjungan Anda': 'Thank you for your visit',
    };
    const POLA = [
        [/^(\d+) belum terkirim$/, '$1 not sent'], [/^stok (.+)$/, 'stock $1'], [/^(.+), dibuka (.+)$/, '$1, opened $2'], [/^Sementara (.+)$/, 'Temporary $1'], [/^(\d+) transaksi$/, '$1 transactions'],
        [/^Shift ditutup\. Selisih (.+)\.$/, 'Shift closed. Difference $1.'], [/^Menutup shift perlu internet\. (.+)$/, 'Closing a shift needs internet. $1'],
        [/^Kurangi (.+)$/, 'Decrease $1'], [/^Tambah (.+)$/, 'Increase $1'], [/^Jumlah (.+)$/, 'Quantity of $1'], [/^Lot atau seri (.+)$/, 'Lot or serial of $1'],
    ];
    const kode = localStorage.getItem('bahasa') || (/^(id|ms|jv)/.test(navigator.language) ? 'id' : 'en');
    window.kasirBahasa = kode;
    const kata = (t) => {
        const k = t.trim().replace(/\s+/g, ' ');
        if (! k) return t;
        let b = EN[k];
        if (b === undefined) for (const [p, ke] of POLA) if (p.test(k)) { b = k.replace(p, ke); break; }
        return b === undefined || b === k ? t : t.replace(t.trim(), () => b);
    };
    const ganti = (n) => {
        if (n.nodeType === 3) { const b = kata(n.data); if (b !== n.data) n.data = b; return; }
        if (n.nodeType !== 1 || n.closest('footer')) return;
        for (const a of ['placeholder', 'aria-label']) { const l = n.getAttribute(a); if (l) { const b = kata(l); if (b !== l) n.setAttribute(a, b); } }
        n.childNodes.forEach(ganti);
    };
    const tombol = document.createElement('button');
    tombol.type = 'button'; tombol.className = 'kecil'; tombol.id = 'bahasa'; tombol.lang = kode === 'id' ? 'en' : 'id';
    tombol.textContent = kode === 'id' ? 'English' : 'Bahasa Indonesia';
    tombol.onclick = () => { localStorage.setItem('bahasa', tombol.lang); location.reload(); };
    document.querySelector('header').append(tombol);
    if (kode !== 'en') return;
    document.documentElement.lang = 'en'; document.title = EN['Kasir luring'];
    ganti(document.body);
    new MutationObserver((m) => m.forEach((x) => x.type === 'characterData' ? ganti(x.target) : x.addedNodes.forEach(ganti))).observe(document.body, { childList: true, subtree: true, characterData: true });
})();
