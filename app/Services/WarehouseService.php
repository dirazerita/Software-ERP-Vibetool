<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\Document;
use App\Models\Location;
use App\Models\Picking;
use App\Models\StockBalance;
use Illuminate\Support\Facades\DB;

/** Tugas gudang: ambil, kemas, dan simpan ke rak. */
class WarehouseService
{
    /** Buat tugas dari pesanan atau penerimaan, lengkap dengan saran rak. */
    public static function createFrom(Document $doc, string $kind): Picking
    {
        return DB::transaction(function () use ($doc, $kind) {
            $task = Picking::create(['kind' => $kind, 'document_id' => $doc->id, 'warehouse_id' => $doc->warehouse_id]);
            foreach ($doc->lines()->with('product')->get() as $line) {
                if ($line->product?->type !== 'stok') {
                    continue;
                }
                $need = round(($line->qty - ($doc->type === 'pesanan_jual' ? $line->qty_done : 0)) * $line->factor, 4);
                if ($kind === 'simpan') {
                    $task->lines()->create(['product_id' => $line->product_id, 'qty' => $need, 'lot_number' => $line->lot_number, 'location_id' => static::suggestLocation($line->product_id, $doc->warehouse_id)]);

                    continue;
                }
                // Ambil dari lot yang paling dulu kedaluwarsa, urut kode rak supaya jalannya pendek.
                $rows = StockBalance::leftJoin('lots', 'lots.id', '=', 'stock_balances.lot_id')->leftJoin('locations', 'locations.id', '=', 'stock_balances.location_id')
                    ->where('stock_balances.product_id', $line->product_id)->where('stock_balances.warehouse_id', $doc->warehouse_id)->where('stock_balances.qty', '>', 0)
                    ->select('stock_balances.*', 'lots.number as lot_no', 'lots.expired_at as exp', 'locations.code as rak')->get()->sortBy(fn ($r) => [$r->exp ?? '9999', $r->rak ?? '']);
                foreach ($rows as $r) {
                    $take = min($need, $r->qty);
                    if ($take <= 0) {
                        break;
                    }
                    $task->lines()->create(['product_id' => $line->product_id, 'qty' => $take, 'lot_number' => $r->lot_no, 'location_id' => $r->location_id ?: null]);
                    $need = round($need - $take, 4);
                }
                $need > 0 && $task->lines()->create(['product_id' => $line->product_id, 'qty' => $need]);
            }
            if ($task->lines()->count() === 0) {
                throw new BizException('Tidak ada barang berstok di dokumen ini.');
            }

            return $task;
        });
    }

    /** Rak yang sudah berisi produk yang sama, atau rak kosong pertama. */
    public static function suggestLocation(int $productId, int $warehouseId): ?int
    {
        $same = StockBalance::where('product_id', $productId)->where('warehouse_id', $warehouseId)->where('location_id', '>', 0)->where('qty', '>', 0)->orderBy('qty')->value('location_id');

        return $same ?: Location::where('warehouse_id', $warehouseId)->where('is_active', true)
            ->whereNotIn('id', StockBalance::where('warehouse_id', $warehouseId)->where('qty', '>', 0)->where('location_id', '>', 0)->select('location_id'))->orderBy('code')->value('id');
    }

    public static function finish(Picking $task): void
    {
        DB::transaction(function () use ($task) {
            foreach ($task->lines()->with('product')->get() as $line) {
                $line->done_qty > 0 || $line->update(['done_qty' => $line->qty]);
                // Simpan ke rak: barang yang tadinya tanpa rak dipindah ke rak pilihan.
                if ($task->kind === 'simpan' && $line->location_id) {
                    StockService::transfer($line->product, $task->warehouse_id, $task->warehouse_id, $line->done_qty, ['to_location_id' => $line->location_id, 'lot_number' => $line->lot_number, 'source' => $task, 'kind' => 'transfer', 'description' => 'Simpan ke rak '.$task->number]);
                }
            }
            $task->update(['status' => 'selesai', 'done_at' => now()]);
        });
    }
}
