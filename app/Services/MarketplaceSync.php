<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\ImportBatch;
use App\Models\MarketplaceItem;
use App\Models\MarketplaceShop;
use App\Models\Product;
use App\Models\StockBalance;
use App\Services\Marketplace\Driver;
use App\Services\Marketplace\Lazada;
use App\Services\Marketplace\Shopee;
use App\Services\Marketplace\Tiktok;
use App\Support\Tenant;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** Sinkron langsung: pesanan masuk dan stok keluar untuk toko yang sudah memberi izin. */
class MarketplaceSync
{
    public const DRIVERS = ['shopee' => Shopee::class, 'tiktok' => Tiktok::class, 'lazada' => Lazada::class];

    public const NAMES = ['shopee' => 'Shopee', 'tiktok' => 'Tokopedia & Shop', 'lazada' => 'Lazada'];

    public static function driver(string $platform, ?MarketplaceShop $shop = null): Driver
    {
        $class = self::DRIVERS[$platform] ?? abort(404);

        return new $class($shop);
    }

    /** Alamat izin. Penanda acaknya diperiksa lagi saat penjual kembali. */
    public static function connectUrl(string $platform): string
    {
        if (! (self::DRIVERS[$platform] ?? abort(404))::ready()) {
            throw new BizException('Isi dulu kunci aplikasi '.self::NAMES[$platform].' di Pengaturan > Perusahaan > Marketplace.');
        }
        $state = bin2hex(random_bytes(20));
        session(['market' => ['state' => $state, 'perusahaan' => Tenant::id(), 'platform' => $platform]]);

        return static::driver($platform)->authUrl(route('marketplace.kembali', $platform), $state);
    }

    public static function connect(string $platform, array $query): int
    {
        $rows = static::driver($platform)->exchange($query);
        if (! $rows) {
            throw new BizException('Tidak ada toko yang diberi izin.');
        }
        foreach ($rows as $row) {
            $shop = MarketplaceShop::withoutGlobalScopes()->where('platform', $platform)->where('external_id', $row['external_id'])->first();
            if ($shop && (int) $shop->company_id !== Tenant::id()) {
                throw new BizException('Toko '.$row['name'].' sudah tersambung ke perusahaan lain di sini.');
            }
            ($shop ?? new MarketplaceShop(['platform' => $platform, 'warehouse_id' => Tenant::setting('stock.default_warehouse')]))->fill($row + ['status' => 'aktif', 'last_error' => null])->save();
        }

        return count($rows);
    }

    /** Token diperbarui satu proses saja, karena token penyegar Shopee hanya berlaku sekali. */
    protected static function fresh(MarketplaceShop $shop): Driver
    {
        if (! $shop->expires_at || $shop->expires_at < now()->addMinutes(10)) {
            Cache::lock('market:'.$shop->id, 60)->block(20, function () use ($shop) {
                $shop->refresh();
                if (! $shop->expires_at || $shop->expires_at < now()->addMinutes(10)) {
                    $shop->update(static::driver($shop->platform, $shop)->refresh());
                }
            });
        }

        return static::driver($shop->platform, $shop);
    }

    /** @return array{masuk: int, batal: int, gagal: array} */
    public static function pullOrders(MarketplaceShop $shop): array
    {
        $until = now();
        // Mundur sedikit supaya pesanan di perbatasan waktu tidak terlewat; yang sudah ada akan dilewati.
        $from = ($shop->orders_synced_at ?? now()->subDays(7))->copy()->subMinutes(30);
        $partner = MarketplaceService::buyer($shop->platform);
        $in = $void = 0;
        $failed = [];
        foreach (static::fresh($shop)->orders($from, $until) as $o) {
            try {
                $old = MarketplaceService::existing($shop->platform, $o['nomor']);
                if ($o['status'] === 'batal') {
                    if ($old) {
                        DocumentService::cancel($old, 'Dibatalkan di marketplace');
                        $void++;
                    }
                } elseif ($o['status'] === 'bayar' && ! $old) {
                    MarketplaceService::order($partner, $shop->platform, $o, $shop->post_orders, $shop->warehouse_id);
                    $in++;
                }
            } catch (BizException $e) {
                $failed[] = ['nomor' => $o['nomor'], 'sebab' => $e->getMessage()];
            }
        }
        // Pesanan yang gagal dicoba lagi pada sinkron berikutnya, paling lama 3 hari ke belakang.
        $shop->update(['orders_synced_at' => $failed ? $from->copy()->addMinutes(30)->max(now()->subDays(3)) : $until, 'last_error' => $failed ? count($failed).' pesanan gagal: '.$failed[0]['nomor'].', '.$failed[0]['sebab'] : null]);
        ($in || $failed) && ImportBatch::create(['source' => 'marketplace:'.$shop->platform, 'total' => $in + count($failed), 'success' => $in, 'failed' => count($failed), 'errors' => array_slice($failed, 0, 200), 'user_id' => auth()->id()]);

        return ['masuk' => $in, 'batal' => $void, 'gagal' => $failed];
    }

    /** Pasangkan barang di marketplace dengan produk lewat SKU. */
    public static function syncItems(MarketplaceShop $shop): array
    {
        $n = $match = 0;
        $seen = [];
        foreach (static::fresh($shop)->items() as $i) {
            $product = $i['sku'] !== '' ? ProductService::find($i['sku']) : null;
            $row = MarketplaceItem::firstOrNew(['marketplace_shop_id' => $shop->id, 'item_id' => $i['item'], 'variant_id' => $i['varian']]);
            $row->fill(['external_warehouse' => $i['gudang'], 'sku' => $i['sku'], 'name' => mb_substr((string) $i['nama'], 0, 250), 'product_id' => $product?->id ?? $row->product_id])->save();
            $seen[] = $row->id;
            $n++;
            $match += $row->product_id ? 1 : 0;
        }
        MarketplaceItem::where('marketplace_shop_id', $shop->id)->pluck('id')->diff($seen)->chunk(500)->each(fn ($ids) => MarketplaceItem::whereIn('id', $ids)->delete());

        return ['barang' => $n, 'cocok' => $match];
    }

    public static function sellable(Product $p, ?int $warehouseId): int
    {
        $have = $warehouseId ? (float) StockBalance::where('product_id', $p->id)->where('warehouse_id', $warehouseId)->sum('qty') : (float) $p->qty_on_hand;

        return max(0, (int) floor($have - StockService::reserved($p->id, $warehouseId)));
    }

    /** Kirim hanya barang yang jumlahnya berubah sejak kiriman terakhir. */
    public static function pushStock(MarketplaceShop $shop): array
    {
        $driver = static::fresh($shop);
        $sent = $bad = 0;
        foreach (MarketplaceItem::with('product')->where('marketplace_shop_id', $shop->id)->whereNotNull('product_id')->orderBy('id')->get() as $item) {
            if (! $item->product || $item->product->type !== 'stok') {
                continue;
            }
            $qty = static::sellable($item->product, $shop->warehouse_id);
            if ($item->sent_stock !== null && (int) $item->sent_stock === $qty && ! $item->error) {
                continue;
            }
            try {
                $driver->push($item, $qty);
                $item->update(['sent_stock' => $qty, 'sent_at' => now(), 'error' => null]);
                $sent++;
            } catch (BizException $e) {
                $item->update(['error' => mb_substr($e->getMessage(), 0, 250)]);
                $bad++;
            }
        }
        $shop->update(['stock_synced_at' => now()]);

        return ['terkirim' => $sent, 'gagal' => $bad];
    }

    /** Dipanggil terjadwal tiap 10 menit. */
    public static function all(): int
    {
        $n = 0;
        foreach (MarketplaceShop::where('status', 'aktif')->get() as $shop) {
            try {
                $shop->pull_orders && $n += static::pullOrders($shop)['masuk'];
                if ($shop->push_stock) {
                    $shop->items()->exists() || static::syncItems($shop);
                    static::pushStock($shop);
                }
            } catch (Throwable $e) {
                $e instanceof BizException || report($e);
                $expired = $shop->refresh_expires_at && $shop->refresh_expires_at < now();
                $shop->update(['last_error' => mb_substr($e instanceof BizException ? $e->getMessage() : 'Marketplace tidak bisa dihubungi.', 0, 500)] + ($expired ? ['status' => 'izin habis'] : []));
            }
        }

        return $n;
    }
}
