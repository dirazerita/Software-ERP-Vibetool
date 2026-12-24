<?php

namespace App\Services\Marketplace;

use App\Exceptions\BizException;
use App\Models\MarketplaceItem;
use App\Models\MarketplaceShop;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Penghubung satu marketplace. Turunannya mengubah jawaban masing-masing menjadi bentuk yang sama:
 * pesanan ['nomor', 'status' => bayar|batal|lewat, 'tanggal', 'pembeli', 'alamat', 'ongkir', 'potongan', 'baris' => [['sku', 'nama', 'qty', 'harga']]]
 * barang ['item', 'varian', 'gudang', 'sku', 'nama'].
 */
abstract class Driver
{
    public function __construct(protected ?MarketplaceShop $shop = null) {}

    /** Kunci di Pengaturan (market.{platform}.*) yang wajib diisi. */
    abstract public static function needs(): array;

    abstract public function authUrl(string $callback, string $state): string;

    /** Tukar kode izin menjadi token. Hasilnya daftar toko siap simpan. */
    abstract public function exchange(array $query): array;

    /** @return array token baru untuk toko ini */
    abstract public function refresh(): array;

    abstract public function orders(Carbon $from, Carbon $to): iterable;

    abstract public function items(): iterable;

    /** @param MarketplaceItem $item kirim jumlah siap jual */
    abstract public function push(MarketplaceItem $item, int $qty): void;

    protected static function key(): string
    {
        return strtolower(class_basename(static::class));
    }

    public static function ready(): bool
    {
        foreach (static::needs() as $k) {
            if (blank(Tenant::setting('market.'.static::key().'.'.$k))) {
                return false;
            }
        }

        return true;
    }

    protected static function conf(string $k): string
    {
        return trim((string) Tenant::setting('market.'.static::key().'.'.$k));
    }

    protected function http(): PendingRequest
    {
        return Http::timeout(config('erp.http_timeout'))->acceptJson()->retry(2, 500, fn ($e) => ! method_exists($e, 'getCode') || $e->getCode() >= 500, false);
    }

    protected function fail(?string $why): never
    {
        throw new BizException(mb_substr($why ?: 'Marketplace menolak permintaan.', 0, 300));
    }

    protected function time(int|string $seconds): Carbon
    {
        return Carbon::createFromTimestamp((int) $seconds)->setTimezone(config('app.timezone'));
    }
}
