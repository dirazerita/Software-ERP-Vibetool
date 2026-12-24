<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\IotDevice;
use App\Models\Lot;
use App\Models\RfidTag;
use App\Models\StockEntry;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Tag RFID: pindah lewat gerbang dan hitung stok tanpa membuka karton. Stok hanya berubah setelah petugas memproses drafnya. */
class RfidService
{
    protected static function clean(array $epcs): array
    {
        return array_values(array_unique(array_filter(array_map(fn ($e) => is_scalar($e) ? strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', (string) $e)) : '', array_slice($epcs, 0, 5000)))));
    }

    /** @return array{dikenal: int, asing: int, pindah: int} */
    public static function read(IotDevice $d, array $epcs): array
    {
        $epcs = static::clean($epcs);
        $tags = RfidTag::with('product')->where('is_active', true)->whereIn('epc', $epcs)->get();
        $moved = 0;
        if ($d->mode === 'gerbang' && $d->warehouse_id) {
            $moved = DB::transaction(fn () => static::gate($d, $tags));
        }
        RfidTag::whereIn('id', $tags->pluck('id'))->update(['last_seen_at' => now()] + ($d->mode === 'gerbang' && $d->warehouse_id ? ['warehouse_id' => $d->warehouse_id, 'location_id' => $d->location_id] : []));
        Cache::put('rfid:'.$d->id, array_values(array_unique([...Cache::get('rfid:'.$d->id, []), ...$epcs])), now()->addHours(4));

        return ['dikenal' => $tags->count(), 'asing' => count($epcs) - $tags->count(), 'pindah' => $moved];
    }

    /** Barang yang lewat gerbang menjadi baris di satu draf transfer per hari dan gudang asal. */
    protected static function gate(IotDevice $d, Collection $tags): int
    {
        $n = 0;
        foreach ($tags->filter(fn ($t) => $t->product_id && $t->warehouse_id && $t->warehouse_id !== $d->warehouse_id)->groupBy('warehouse_id') as $from => $group) {
            $entry = StockEntry::firstOrCreate(['type' => 'transfer', 'status' => 'draft', 'warehouse_id' => $from, 'to_warehouse_id' => $d->warehouse_id, 'date' => now()->format('Y-m-d'), 'reason' => 'RFID '.$d->code], ['notes' => 'Terbaca di gerbang '.$d->name]);
            foreach ($group as $t) {
                $line = $entry->lines()->firstOrNew(['product_id' => $t->product_id, 'lot_number' => $t->lot_number]);
                $line->qty = ($line->qty ?? 0) + $t->qty;
                $line->to_location_id = $d->location_id;
                $line->save();
                $n++;
            }
        }

        return $n;
    }

    public static function scanned(IotDevice $d): array
    {
        return Cache::get('rfid:'.$d->id, []);
    }

    public static function reset(IotDevice $d): void
    {
        Cache::forget('rfid:'.$d->id);
    }

    /** Bandingkan yang terbaca dengan yang seharusnya ada. */
    public static function compare(int $warehouseId, array $epcs): array
    {
        $epcs = static::clean($epcs);
        $read = RfidTag::with('product')->where('is_active', true)->whereIn('epc', $epcs)->get()->keyBy('epc');
        $here = RfidTag::with('product')->where('is_active', true)->where('warehouse_id', $warehouseId)->whereNotNull('product_id')->get()->keyBy('epc');
        $rows = [];
        foreach ($here->merge($read)->filter(fn ($t) => $t->product_id)->groupBy(fn ($t) => $t->product_id.'|'.$t->lot_number) as $g) {
            $t = $g->first();
            $lot = $t->lot_number ? (Lot::where('product_id', $t->product_id)->where('number', $t->lot_number)->value('id') ?? -1) : null;
            $rows[] = ['product_id' => $t->product_id, 'lot' => $t->lot_number, 'nama' => $t->product?->name, 'terbaca' => (float) $g->whereIn('epc', $read->keys())->sum('qty'), 'tag' => (float) $g->whereIn('epc', $here->keys())->sum('qty'), 'stok' => StockService::onHand($t->product_id, $warehouseId, null, $lot)];
        }

        return ['baris' => $rows, 'hilang' => $here->keys()->diff($read->keys())->values()->all(), 'asing' => array_values(array_diff($epcs, $read->keys()->all()))];
    }

    /** Draf opname dari hasil baca. */
    public static function opname(int $warehouseId, array $epcs): StockEntry
    {
        $rows = array_filter(static::compare($warehouseId, $epcs)['baris'], fn ($r) => abs($r['terbaca'] - $r['stok']) > 0.0001);
        if (! $rows) {
            throw new BizException('Hasil baca sama dengan stok. Tidak ada yang perlu disesuaikan.');
        }

        return DB::transaction(function () use ($rows, $warehouseId) {
            $e = StockEntry::create(['type' => 'opname', 'date' => now(), 'warehouse_id' => $warehouseId, 'reason' => 'Hitung RFID']);
            foreach ($rows as $r) {
                $e->lines()->create(['product_id' => $r['product_id'], 'lot_number' => $r['lot'], 'system_qty' => $r['stok'], 'qty' => $r['terbaca']]);
            }

            return $e;
        });
    }
}
