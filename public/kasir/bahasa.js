// Layar kasir ditulis dalam bahasa Indonesia. Bila bahasa lain dipilih, teks yang tampil diganti di sini.
(() => {
    const KAMUS = {
        en: {
            'Kasir luring': 'Offline POS', 'Kasir': 'POS', 'Tidak tersambung ke server.': 'Not connected to the server.', 'Server sedang bermasalah.': 'The server is having a problem.', 'Permintaan ditolak.': 'The request was rejected.', 'Tersambung': 'Online',
            'Luring': 'Offline', 'Masuk ke kasir': 'Sign in to the POS', 'Kata sandi': 'Password', 'Kode autentikator': 'Authenticator code', 'Masuk': 'Sign in', 'Masuk pertama kali perlu internet. Setelah itu kasir tetap bisa dipakai tanpa internet.': 'The first sign-in needs internet. After that the POS keeps working without it.',
            'Menyiapkan kasir': 'Preparing the POS', 'Barang dan harga sedang disimpan ke perangkat ini.': 'Items and prices are being saved to this device.', 'Coba lagi': 'Try again', 'Buka shift': 'Open shift', 'Mesin kasir': 'Register', 'Uang tunai di laci (Rp)': 'Cash in drawer (Rp)',
            'Mulai berjualan': 'Start selling', 'Membuka dan menutup shift perlu internet.': 'Opening and closing a shift needs internet.', 'Pindai kode batang atau ketik nama barang': 'Scan a barcode or type an item name', 'Cari barang': 'Search items', 'Pelanggan': 'Customer', 'Pelanggan umum': 'Walk-in customer',
            'Perbarui harga': 'Update prices', 'Tutup shift': 'Close shift', 'Keluar': 'Sign out', 'Barang tidak ditemukan.': 'Item not found.', 'Diskon %': 'Discount %', 'Nomor lot atau seri': 'Lot or serial number',
            'Pajak': 'Tax', 'Bayar': 'Pay', 'Keranjang kosong.': 'The cart is empty.', 'Tutup': 'Close', 'Tagihan': 'Amount due', 'Cara bayar': 'Payment method',
            'Uang diterima': 'Cash received', 'Kembalian': 'Change', 'Selesaikan': 'Complete', 'Kembali ke keranjang': 'Back to cart', 'Pilih pelanggan dulu untuk bayar nanti.': 'Choose a customer first to pay later.', 'Uang yang diterima masih kurang.': 'The money received is not enough.',
            'Pembayaran non-tunai harus sama dengan tagihan.': 'Non-cash payment must equal the amount due.', 'Potongan': 'Discount', 'Tersimpan di perangkat ini. Terkirim sendiri saat tersambung.': 'Saved on this device. It is sent automatically once online.', 'Cetak': 'Print', 'Belum terkirim': 'Not sent yet', 'Menunggu tersambung': 'Waiting for a connection',
            'Semua penjualan sudah terkirim.': 'All sales have been sent.', 'Kirim sekarang': 'Send now', 'Seharusnya di laci': 'Expected in drawer', 'Uang tunai dihitung': 'Cash counted', 'Batal': 'Cancel', 'Tunai': 'Cash',
            'Transfer bank': 'Bank transfer', 'Kartu': 'Card', 'Bon (bayar nanti)': 'On account (pay later)', 'Terima kasih atas kunjungan Anda': 'Thank you for your visit',
        },
        ms: {
            'Kasir luring': 'POS luar talian', 'Kasir': 'Juruwang', 'Tidak tersambung ke server.': 'Tidak disambungkan ke pelayan.', 'Server sedang bermasalah.': 'Pelayan sedang bermasalah.', 'Permintaan ditolak.': 'Permintaan ditolak.', 'Tersambung': 'Disambungkan',
            'Luring': 'Luar talian', 'Masuk ke kasir': 'Log masuk ke POS', 'Kata sandi': 'Kata laluan', 'Kode autentikator': 'Kod pengesah', 'Masuk': 'Masuk', 'Masuk pertama kali perlu internet. Setelah itu kasir tetap bisa dipakai tanpa internet.': 'Log masuk kali pertama memerlukan internet. Selepas itu POS tetap boleh digunakan tanpa internet.',
            'Menyiapkan kasir': 'Menyediakan POS', 'Barang dan harga sedang disimpan ke perangkat ini.': 'Barang dan harga sedang disimpan ke peranti ini.', 'Coba lagi': 'Cuba lagi', 'Buka shift': 'Buka syif', 'Mesin kasir': 'Mesin daftar tunai', 'Uang tunai di laci (Rp)': 'Wang tunai dalam laci (Rp)',
            'Mulai berjualan': 'Mula berjualan', 'Membuka dan menutup shift perlu internet.': 'Membuka dan menutup syif memerlukan internet.', 'Pindai kode batang atau ketik nama barang': 'Imbas kod bar atau taip nama barang', 'Cari barang': 'Cari barang', 'Pelanggan': 'Pelanggan', 'Pelanggan umum': 'Pelanggan umum',
            'Perbarui harga': 'Kemas kini harga', 'Tutup shift': 'Tutup syif', 'Keluar': 'Keluar', 'Barang tidak ditemukan.': 'Barang tidak dijumpai.', 'Diskon %': 'Diskaun %', 'Nomor lot atau seri': 'Nombor lot atau siri',
            'Pajak': 'Cukai', 'Bayar': 'Bayar', 'Keranjang kosong.': 'Troli kosong.', 'Tutup': 'Tutup', 'Tagihan': 'Bil', 'Cara bayar': 'Cara bayaran',
            'Uang diterima': 'Wang diterima', 'Kembalian': 'Wang baki', 'Selesaikan': 'Selesaikan', 'Kembali ke keranjang': 'Kembali ke troli', 'Pilih pelanggan dulu untuk bayar nanti.': 'Pilih pelanggan dahulu untuk bayar kemudian.', 'Uang yang diterima masih kurang.': 'Wang yang diterima masih kurang.',
            'Pembayaran non-tunai harus sama dengan tagihan.': 'Bayaran bukan tunai mesti sama dengan bil.', 'Potongan': 'Potongan', 'Tersimpan di perangkat ini. Terkirim sendiri saat tersambung.': 'Disimpan pada peranti ini. Dihantar sendiri apabila disambungkan.', 'Cetak': 'Cetak', 'Belum terkirim': 'Belum dihantar', 'Menunggu tersambung': 'Menunggu sambungan',
            'Semua penjualan sudah terkirim.': 'Semua jualan sudah dihantar.', 'Kirim sekarang': 'Hantar sekarang', 'Seharusnya di laci': 'Sepatutnya dalam laci', 'Uang tunai dihitung': 'Wang tunai dikira', 'Batal': 'Batal', 'Tunai': 'Tunai',
            'Transfer bank': 'Pindahan bank', 'Kartu': 'Kad', 'Bon (bayar nanti)': 'Hutang (bayar kemudian)', 'Terima kasih atas kunjungan Anda': 'Terima kasih atas kunjungan anda',
        },
        zh: {
            'Kasir luring': '离线收银', 'Kasir': '收银', 'Tidak tersambung ke server.': '未连接到服务器。', 'Server sedang bermasalah.': '服务器出现问题。', 'Permintaan ditolak.': '请求被拒绝。', 'Tersambung': '已连接',
            'Luring': '离线', 'Masuk ke kasir': '登录收银', 'Kata sandi': '密码', 'Kode autentikator': '身份验证器验证码', 'Masuk': '进', 'Masuk pertama kali perlu internet. Setelah itu kasir tetap bisa dipakai tanpa internet.': '首次登录需要联网。之后即使没有网络也可使用收银。',
            'Menyiapkan kasir': '正在准备收银', 'Barang dan harga sedang disimpan ke perangkat ini.': '正在将商品和价格保存到此设备。', 'Coba lagi': '重试', 'Buka shift': '开班', 'Mesin kasir': '收银机', 'Uang tunai di laci (Rp)': '钱箱现金（Rp）',
            'Mulai berjualan': '开始销售', 'Membuka dan menutup shift perlu internet.': '开班和交班需要联网。', 'Pindai kode batang atau ketik nama barang': '扫描条码或输入商品名称', 'Cari barang': '搜索商品', 'Pelanggan': '客户', 'Pelanggan umum': '散客',
            'Perbarui harga': '更新价格', 'Tutup shift': '交班', 'Keluar': '出', 'Barang tidak ditemukan.': '未找到商品。', 'Diskon %': '折扣 %', 'Nomor lot atau seri': '批次号或序列号',
            'Pajak': '税', 'Bayar': '付款', 'Keranjang kosong.': '购物车为空。', 'Tutup': '关闭', 'Tagihan': '账单', 'Cara bayar': '付款方式',
            'Uang diterima': '收款金额', 'Kembalian': '找零', 'Selesaikan': '完成', 'Kembali ke keranjang': '返回购物车', 'Pilih pelanggan dulu untuk bayar nanti.': '稍后付款请先选择客户。', 'Uang yang diterima masih kurang.': '收款金额不足。',
            'Pembayaran non-tunai harus sama dengan tagihan.': '非现金付款必须等于应付金额。', 'Potongan': '折扣', 'Tersimpan di perangkat ini. Terkirim sendiri saat tersambung.': '已保存在此设备。联网后自动发送。', 'Cetak': '打印', 'Belum terkirim': '未发送', 'Menunggu tersambung': '等待连接',
            'Semua penjualan sudah terkirim.': '所有销售均已发送。', 'Kirim sekarang': '立即发送', 'Seharusnya di laci': '钱箱应有金额', 'Uang tunai dihitung': '实点现金', 'Batal': '取消', 'Tunai': '现金',
            'Transfer bank': '银行转账', 'Kartu': '银行卡', 'Bon (bayar nanti)': '挂账（稍后付款）', 'Terima kasih atas kunjungan Anda': '感谢您的光临',
        },
    };
    const POLA = [
        [/^(\d+) belum terkirim$/, { en: '$1 not sent', ms: '$1 belum dihantar', zh: '$1 笔未发送' }],
        [/^stok (.+)$/, { en: 'stock $1', ms: 'stok $1', zh: '库存 $1' }],
        [/^(.+), dibuka (.+)$/, { en: '$1, opened $2', ms: '$1, dibuka $2', zh: '$1，开班时间 $2' }],
        [/^Sementara (.+)$/, { en: 'Temporary $1', ms: 'Sementara $1', zh: '临时单 $1' }],
        [/^(\d+) transaksi$/, { en: '$1 transactions', ms: '$1 transaksi', zh: '$1 笔交易' }],
        [/^Shift ditutup\. Selisih (.+)\.$/, { en: 'Shift closed. Difference $1.', ms: 'Syif ditutup. Perbezaan $1.', zh: '已交班。差异 $1。' }],
        [/^Menutup shift perlu internet\. (.+)$/, { en: 'Closing a shift needs internet. $1', ms: 'Menutup syif memerlukan internet. $1', zh: '交班需要联网。$1' }],
        [/^Kurangi (.+)$/, { en: 'Decrease $1', ms: 'Kurangkan $1', zh: '减少 $1' }],
        [/^Tambah (.+)$/, { en: 'Increase $1', ms: 'Tambah $1', zh: '增加 $1' }],
        [/^Jumlah (.+)$/, { en: 'Quantity of $1', ms: 'Kuantiti $1', zh: '$1 的数量' }],
        [/^Lot atau seri (.+)$/, { en: 'Lot or serial of $1', ms: 'Lot atau siri $1', zh: '$1 的批次号或序列号' }],
    ];
    const NAMA = { id: 'Bahasa Indonesia', en: 'English', ms: 'Bahasa Melayu', zh: '简体中文' };
    const dulu = localStorage.getItem('bahasa'), kode = NAMA[dulu] ? dulu : (/^(id|jv|su)/.test(navigator.language) ? 'id' : (NAMA[navigator.language.slice(0, 2)] ? navigator.language.slice(0, 2) : 'en'));
    window.kasirBahasa = kode;
    const kata = (t) => {
        const k = t.trim().replace(/\s+/g, ' ');
        if (! k) return t;
        let b = KAMUS[kode][k];
        if (b === undefined) for (const [p, ke] of POLA) if (p.test(k)) { b = k.replace(p, ke[kode]); break; }
        return b === undefined || b === k ? t : t.replace(t.trim(), () => b);
    };
    const ganti = (n) => {
        if (n.nodeType === 3) { const b = kata(n.data); if (b !== n.data) n.data = b; return; }
        if (n.nodeType !== 1 || n.closest('footer')) return;
        for (const a of ['placeholder', 'aria-label']) { const l = n.getAttribute(a); if (l) { const b = kata(l); if (b !== l) n.setAttribute(a, b); } }
        n.childNodes.forEach(ganti);
    };
    const pilih = document.createElement('select');
    pilih.id = 'bahasa'; pilih.className = 'kecil'; pilih.setAttribute('aria-label', 'Bahasa / Language');
    for (const [k, n] of Object.entries(NAMA)) { const o = new Option(n, k, false, k === kode); o.lang = k; pilih.add(o); }
    pilih.onchange = () => { localStorage.setItem('bahasa', pilih.value); location.reload(); };
    document.querySelector('header').append(pilih);
    if (kode === 'id') return;
    document.documentElement.lang = kode; document.title = KAMUS[kode]['Kasir luring'];
    ganti(document.body);
    new MutationObserver((m) => m.forEach((x) => x.type === 'characterData' ? ganti(x.target) : x.addedNodes.forEach(ganti))).observe(document.body, { childList: true, subtree: true, characterData: true });
})();
