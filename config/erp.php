<?php

$n = fn (string $format, string $column = 'number') => ['format' => $format, 'column' => $column];

return [
    'name' => env('APP_NAME', 'ERP Vibetool'),
    'version' => '1.0.0',

    /*
    | Merek. Teksnya persis permintaan pemilik; "Vibetool.Id" menjadi tautan.
    */
    'brand' => [
        'text' => 'Dibuat Oleh : Harindra Darmawan. Powered By Vibetool.Id',
        'before' => 'Dibuat Oleh : Harindra Darmawan. Powered By ',
        'link_text' => 'Vibetool.Id',
        'url' => 'https://vibetool.id',
    ],

    /*
    | Mode demo menampilkan akun contoh di halaman masuk. Matikan di server sungguhan.
    */
    'demo' => (bool) env('ERP_DEMO', false),

    'numbering' => [
        'documents.penawaran' => $n('PNW/{YYYY}/{MM}/{####}'),
        'documents.pesanan_jual' => $n('SO/{YYYY}/{MM}/{####}'),
        'documents.pengiriman' => $n('SJ/{YYYY}/{MM}/{####}'),
        'documents.faktur_jual' => $n('INV/{YYYY}/{MM}/{####}'),
        'documents.retur_jual' => $n('RJ/{YYYY}/{MM}/{####}'),
        'documents.permintaan_beli' => $n('PR/{YYYY}/{MM}/{####}'),
        'documents.rfq' => $n('RFQ/{YYYY}/{MM}/{####}'),
        'documents.pesanan_beli' => $n('PO/{YYYY}/{MM}/{####}'),
        'documents.penerimaan' => $n('BTB/{YYYY}/{MM}/{####}'),
        'documents.faktur_beli' => $n('BILL/{YYYY}/{MM}/{####}'),
        'documents.retur_beli' => $n('RB/{YYYY}/{MM}/{####}'),
        'journals' => $n('JU/{YYYY}/{MM}/{#####}'),
        'payments.terima' => $n('BM/{YYYY}/{MM}/{####}'),
        'payments.bayar' => $n('BK/{YYYY}/{MM}/{####}'),
        'cash_transactions.masuk' => $n('KM/{YYYY}/{MM}/{####}'),
        'cash_transactions.keluar' => $n('KK/{YYYY}/{MM}/{####}'),
        'cash_transactions.transfer' => $n('TRF/{YYYY}/{MM}/{####}'),
        'billing_receipts' => $n('TTF/{YYYY}/{MM}/{####}'),
        'stock_entries.transfer' => $n('TS/{YYYY}/{MM}/{####}'),
        'stock_entries.masuk' => $n('AM/{YYYY}/{MM}/{####}'),
        'stock_entries.keluar' => $n('AK/{YYYY}/{MM}/{####}'),
        'stock_entries.opname' => $n('OPN/{YYYY}/{MM}/{####}'),
        'pickings' => $n('GD/{YYYY}/{MM}/{####}'),
        'landed_costs' => $n('LC/{YYYY}/{MM}/{####}'),
        'production_orders' => $n('SPK/{YYYY}/{MM}/{####}'),
        'quality_checks' => $n('QC/{YYYY}/{MM}/{####}'),
        'maintenance_orders' => $n('MNT/{YYYY}/{MM}/{####}'),
        'engineering_changes' => $n('ECN/{YYYY}/{###}'),
        'contracts' => $n('KTR/{YYYY}/{####}'),
        'expense_claims' => $n('KLM/{YYYY}/{MM}/{####}'),
        'employee_loans' => $n('PJM/{YYYY}/{####}'),
        'tickets' => $n('TKT/{YYYY}/{#####}'),
        'service_orders' => $n('SRV/{YYYY}/{MM}/{####}'),
        'incidents' => $n('K3/{YYYY}/{####}'),
        'work_permits' => $n('IK/{YYYY}/{MM}/{####}'),
        'safety_inspections' => $n('ISP/{YYYY}/{MM}/{####}'),
        'payment_batches' => $n('BYR/{YYYY}/{MM}/{####}'),
        'book_entries' => $n('PB/{YYYY}/{MM}/{#####}'),
        'revenue_contracts' => $n('KP/{YYYY}/{####}'),
        'configurations' => $n('KFG/{YYYY}/{MM}/{####}'),
        'weighings' => $n('TMB/{YYYY}/{MM}/{####}'),
        'dining_orders' => $n('MJ/{YYYY}{MM}/{#####}'),
        'consignments' => $n('KNS/{YYYY}/{MM}/{####}'),
        'disassemblies' => $n('BKR/{YYYY}/{MM}/{####}'),
        'shipments' => $n('KRM/{YYYY}/{MM}/{####}'),
        'delivery_routes' => $n('RUT/{YYYY}/{MM}/{####}'),
        'rentals' => $n('RNT/{YYYY}/{MM}/{####}'),
        'projects' => $n('PRJ/{YYYY}/{###}', 'code'),
        'partners' => $n('MTR-{#####}', 'code'),
        'products' => $n('BRG-{#####}', 'sku'),
        'employees' => $n('KRY-{####}', 'code'),
        'assets' => $n('AST-{####}', 'code'),
        'boms' => $n('BOM-{####}', 'code'),
        'machines' => $n('MSN-{###}', 'code'),
    ],

    /*
    | Jenis dokumen. side: jual/beli. to: dokumen lanjutan yang boleh dibuat.
    */
    'documents' => [
        'penawaran' => ['label' => 'Penawaran', 'side' => 'jual', 'module' => 'penjualan', 'to' => ['pesanan_jual', 'faktur_jual']],
        'pesanan_jual' => ['label' => 'Pesanan penjualan', 'side' => 'jual', 'module' => 'penjualan', 'to' => ['pengiriman', 'faktur_jual', 'permintaan_beli']],
        'pengiriman' => ['label' => 'Surat jalan', 'side' => 'jual', 'module' => 'penjualan', 'to' => ['faktur_jual']],
        'faktur_jual' => ['label' => 'Faktur penjualan', 'side' => 'jual', 'module' => 'penjualan', 'to' => ['retur_jual']],
        'retur_jual' => ['label' => 'Retur penjualan', 'side' => 'jual', 'module' => 'penjualan', 'to' => []],
        'permintaan_beli' => ['label' => 'Permintaan pembelian', 'side' => 'beli', 'module' => 'pembelian', 'to' => ['rfq', 'pesanan_beli']],
        'rfq' => ['label' => 'Permintaan penawaran (RFQ)', 'side' => 'beli', 'module' => 'pembelian', 'to' => []],
        'pesanan_beli' => ['label' => 'Pesanan pembelian', 'side' => 'beli', 'module' => 'pembelian', 'to' => ['penerimaan', 'faktur_beli']],
        'penerimaan' => ['label' => 'Penerimaan barang', 'side' => 'beli', 'module' => 'pembelian', 'to' => ['faktur_beli']],
        'faktur_beli' => ['label' => 'Faktur pembelian', 'side' => 'beli', 'module' => 'pembelian', 'to' => ['retur_beli']],
        'retur_beli' => ['label' => 'Retur pembelian', 'side' => 'beli', 'module' => 'pembelian', 'to' => []],
    ],

    'statuses' => [
        'draft' => 'Draf',
        'menunggu' => 'Menunggu persetujuan',
        'ditolak' => 'Ditolak',
        'terbuka' => 'Berjalan',
        'selesai' => 'Selesai',
        'batal' => 'Batal',
    ],

    /*
    | Angka penggajian. Bisa ditimpa per perusahaan di Pengaturan > Perusahaan.
    | Tarif TER ada di App\Services\Pph21. Batas upah JP berlaku mulai Maret 2026.
    */
    'payroll' => [
        'jht_employee' => 2.0,
        'jht_employer' => 3.7,
        'jp_employee' => 1.0,
        'jp_employer' => 2.0,
        'jp_cap' => 11086300,
        'jkk_employer' => 0.24,
        'jkm_employer' => 0.3,
        'health_employee' => 1.0,
        'health_employer' => 4.0,
        'health_cap' => 12000000,
        'work_days' => 22,
    ],

    /*
    | Objek pajak yang sering dipakai: nama, tarif %, dan bagian yang kena pajak bila bukan 100%.
    | Hanya saran isian. Kode lain tetap bisa ditulis, dan yang berlaku adalah daftar di Coretax.
    */
    'pph' => [
        '24-104-01' => ['Jasa teknik', 2.0],
        '24-104-02' => ['Jasa manajemen', 2.0],
        '24-104-03' => ['Jasa konsultan', 2.0],
        '24-100-02' => ['Sewa harta selain tanah dan bangunan', 2.0],
        '24-103-01' => ['Royalti', 15.0],
        '24-102-01' => ['Bunga', 15.0],
        '28-403-02' => ['Sewa tanah dan bangunan', 10.0],
        '28-409-22' => ['Konstruksi oleh usaha kecil', 1.75],
        '28-409-23' => ['Konstruksi tanpa sertifikat', 4.0],
        '28-409-24' => ['Konstruksi oleh usaha menengah atau besar', 2.65],
        '21-100-07' => ['Tenaga ahli perorangan', 5.0, 50.0],
    ],

    'http_timeout' => 15,
];
