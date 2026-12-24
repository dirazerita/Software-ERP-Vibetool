<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\Document;
use App\Models\ImportBatch;
use App\Models\Partner;
use Illuminate\Support\Facades\DB;

/** Mengubah berkas pesanan dari marketplace menjadi pesanan penjualan. */
class MarketplaceService
{
    public const SHOPS = ['tokopedia' => 'Tokopedia', 'shopee' => 'Shopee', 'tiktok' => 'TikTok Shop', 'lazada' => 'Lazada', 'blibli' => 'Blibli', 'lain' => 'Marketplace lain'];

    /** Nama kolom yang dikenali. Judul kolom dibaca tanpa membedakan huruf besar dan tanda baca. */
    public const COLUMNS = [
        'nomor' => ['nomor_pesanan', 'no_pesanan', 'order_id', 'nomor_invoice', 'invoice', 'order_number', 'ordernumber', 'no_order'],
        'sku' => ['nomor_referensi_sku', 'sku', 'seller_sku', 'sellersku', 'nomor_sku', 'sku_penjual', 'merchant_sku', 'sku_induk', 'kode_barang'],
        'nama' => ['nama_produk', 'product_name', 'itemname', 'nama_barang'],
        'qty' => ['jumlah', 'jumlah_produk_dibeli', 'quantity', 'qty', 'total_barang'],
        'harga' => ['harga_setelah_diskon', 'sku_unit_price', 'harga_jual', 'harga_jual_idr', 'unitprice', 'unit_price', 'harga', 'harga_awal', 'sku_unit_original_price'],
        'tanggal' => ['waktu_pesanan_dibuat', 'tanggal_pesanan', 'tanggal_pembayaran', 'created_time', 'createtime', 'order_date', 'tanggal'],
        'pembeli' => ['username_pembeli', 'nama_penerima', 'nama_pembeli', 'recipient', 'buyer_username', 'customer_name', 'customername', 'pembeli'],
        'alamat' => ['alamat_pengiriman', 'alamat', 'detail_address', 'shipping_address'],
        'status' => ['status_pesanan', 'order_status', 'status_terakhir', 'status'],
        'resi' => ['no_resi', 'tracking_id', 'nomor_resi', 'trackingcode', 'awb'],
        'ongkir' => ['ongkos_kirim_dibayar_oleh_pembeli', 'ongkir', 'shipping_fee', 'shippingfee'],
    ];

    public static function import(string $path, string $shop, bool $post = true): array
    {
        $rows = CsvReader::read($path);
        if (! $rows) {
            throw new BizException('Berkasnya kosong atau bukan CSV.');
        }
        $map = [];
        foreach (self::COLUMNS as $key => $names) {
            foreach ($names as $name) {
                if (array_key_exists($name, $rows[0])) {
                    $map[$key] = $name;
                    break;
                }
            }
        }
        foreach (['nomor' => 'nomor pesanan', 'sku' => 'SKU', 'qty' => 'jumlah'] as $key => $label) {
            if (! isset($map[$key])) {
                throw new BizException("Kolom $label tidak ditemukan. Kolom di berkas: ".implode(', ', array_slice(array_keys($rows[0]), 0, 15)).'.');
            }
        }
        $get = fn (array $row, string $key) => isset($map[$key]) ? trim((string) $row[$map[$key]]) : null;
        $orders = [];
        $last = null;
        foreach ($rows as $row) {
            // Sebagian ekspor hanya mengisi nomor pesanan di baris pertama.
            $number = $get($row, 'nomor') ?: $last;
            $last = $number;
            $number && $orders[$number][] = $row;
        }
        $name = self::SHOPS[$shop] ?? $shop;
        $partner = Partner::firstOrCreate(['name' => 'Pembeli '.$name], ['is_customer' => true, 'group' => 'Marketplace']);
        $done = $skipped = 0;
        $failed = [];
        foreach ($orders as $number => $items) {
            if (preg_match('/batal|cancel/i', (string) $get($items[0], 'status')) || Document::where('type', 'pesanan_jual')->where('channel', $shop)->where('reference', (string) $number)->where('status', '!=', 'batal')->exists()) {
                $skipped++;

                continue;
            }
            try {
                $lines = [];
                foreach ($items as $row) {
                    $sku = $get($row, 'sku');
                    $product = $sku ? ProductService::find($sku) : null;
                    if (! $product) {
                        throw new BizException('SKU "'.$sku.'" ('.$get($row, 'nama').') belum ada di data produk.');
                    }
                    $line = ['product_id' => $product->id, 'qty' => CsvReader::number($get($row, 'qty')) ?: 1];
                    if (($price = CsvReader::number($get($row, 'harga'))) !== null) {
                        $line += ['price' => $price, 'discount' => 0];
                    }
                    $lines[] = $line;
                }
                DB::transaction(function () use ($partner, $shop, $number, $get, $items, $lines, $post) {
                    $doc = DocumentService::create('pesanan_jual', [
                        'partner_id' => $partner->id, 'channel' => $shop, 'reference' => (string) $number, 'date' => CsvReader::date($get($items[0], 'tanggal')) ?? now()->format('Y-m-d'), 'tax_inclusive' => true,
                        'shipping' => CsvReader::number($get($items[0], 'ongkir')) ?? 0, 'ship_address' => $get($items[0], 'alamat'), 'notes' => trim('Pembeli: '.$get($items[0], 'pembeli').($get($items[0], 'resi') ? "\nResi: ".$get($items[0], 'resi') : '')),
                    ], $lines);
                    $post && DocumentService::submit($doc);
                });
                $done++;
            } catch (BizException $e) {
                $failed[] = ['nomor' => (string) $number, 'sebab' => $e->getMessage()];
            }
        }
        ImportBatch::create(['source' => 'marketplace:'.$shop, 'total' => count($orders), 'success' => $done, 'failed' => count($failed), 'errors' => array_slice($failed, 0, 200), 'user_id' => auth()->id()]);

        return ['berhasil' => $done, 'lewat' => $skipped, 'gagal' => $failed];
    }
}
