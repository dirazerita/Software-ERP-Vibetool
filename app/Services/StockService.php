<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\Location;
use App\Models\Lot;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockEntry;
use App\Models\StockMove;
use App\Models\Warehouse;
use App\Support\Once;
use App\Support\Rp;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Kartu stok dan nilai persediaan. Nilai dihitung per produk di tingkat perusahaan
 * (rata-rata bergerak atau FIFO), jadi pindah gudang tidak mengubah nilai.
 */
class StockService
{
    /** Barang masuk. Mengembalikan nilai yang masuk. */
    public static function in(Product $product, int $warehouseId, float $qty, float $unitCost, array $opt = []): float
    {
        if ($qty <= 0 || $product->type !== 'stok') {
            return 0;
        }

        return DB::transaction(function () use ($product, $warehouseId, $qty, $unitCost, $opt) {
            $p = static::lock($product);
            $lot = static::lotFor($p, $opt, true, $qty);
            $value = isset($opt['value']) ? round($opt['value'], 2) : round($qty * $unitCost, 2);
            $short = max(0, -$p->qty_on_hand);
            static::move($p, $warehouseId, $qty, $unitCost, $value, $lot, $opt, true, max(0, $qty - $short));

            $before = $p->stock_value;
            $old = $p->qty_on_hand;
            $p->qty_on_hand = round($p->qty_on_hand + $qty, 4);
            $p->stock_value = round($p->stock_value + $value, 2);
            if ($short > 0.0001) {
                // Barang yang sempat keluar minus tadinya dinilai dengan perkiraan; sekarang modal aslinya diketahui.
                $right = $p->qty_on_hand >= 0 ? round($value * $p->qty_on_hand / $qty, 2) : round($before / $old * $p->qty_on_hand, 2);
                $gap = round($p->stock_value - $right, 2);
                Ledger::post(['date' => $opt['date'] ?? now(), 'type' => 'stok', 'description' => 'Penyesuaian modal '.$p->name], [[$p->category?->cogs_account_id ?: 'hpp', $gap, 0], [static::inventoryAccount($p), 0, $gap]]);
                $p->stock_value = $right;
            }
            $p->cost = $p->qty_on_hand > 0 ? round($p->stock_value / $p->qty_on_hand, 6) : $unitCost;
            $p->saveQuietly();
            $product->setRawAttributes($p->getAttributes(), true);

            return $value;
        });
    }

    /** Barang keluar. Mengembalikan nilai pokok yang keluar. */
    public static function out(Product $product, int $warehouseId, float $qty, array $opt = []): float
    {
        if ($qty <= 0) {
            return 0;
        }
        if ($product->type === 'paket') {
            $cost = 0;
            foreach ($product->kits()->with('component')->get() as $kit) {
                $cost += static::out($kit->component, $warehouseId, $qty * $kit->qty, ['description' => 'Isi paket '.$product->name] + $opt);
            }

            return round($cost, 2);
        }
        if ($product->type !== 'stok') {
            return 0;
        }

        return DB::transaction(function () use ($product, $warehouseId, $qty, $opt) {
            $p = static::lock($product);
            $negative = (bool) Tenant::setting('stock.allow_negative', false);
            $picks = static::pick($p, $warehouseId, $qty, $opt, $negative);
            $total = 0.0;
            foreach ($picks as [$locationId, $lotId, $take]) {
                $value = static::consume($p, $take, $lotId, $opt['asal'] ?? null, isset($opt['unit_cost']) ? round($take * $opt['unit_cost'], 2) : null);
                static::move($p, $warehouseId, -$take, $take ? $value / $take : 0, -$value, $lotId ?: null, ['location_id' => $locationId ?: null] + $opt, false);
                $p->qty_on_hand = round($p->qty_on_hand - $take, 4);
                $p->stock_value = abs($p->qty_on_hand) < 0.0001 ? 0 : round($p->stock_value - $value, 2);
                $total += $value;
            }
            if ($p->qty_on_hand > 0) {
                $p->cost = round($p->stock_value / $p->qty_on_hand, 6);
            }
            $p->saveQuietly();
            $product->setRawAttributes($p->getAttributes(), true);

            return round($total, 2);
        });
    }

    /** Pindah gudang atau rak tanpa mengubah nilai. */
    public static function transfer(Product $product, int $from, int $to, float $qty, array $opt = []): void
    {
        if ($qty <= 0 || $product->type !== 'stok') {
            return;
        }
        DB::transaction(function () use ($product, $from, $to, $qty, $opt) {
            $p = static::lock($product);
            foreach (static::pick($p, $from, $qty, $opt, (bool) Tenant::setting('stock.allow_negative', false)) as [$locationId, $lotId, $take]) {
                $value = round($take * $p->cost, 2);
                static::move($p, $from, -$take, $p->cost, -$value, $lotId ?: null, ['location_id' => $locationId ?: null] + $opt, false);
                static::move($p, $to, $take, $p->cost, $value, $lotId ?: null, ['location_id' => $opt['to_location_id'] ?? null] + $opt, false);
            }
        });
    }

    public static function onHand(int $productId, ?int $warehouseId = null, ?int $locationId = null, ?int $lotId = null): float
    {
        return (float) StockBalance::where('product_id', $productId)
            ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->when($locationId !== null, fn ($q) => $q->where('location_id', $locationId))
            ->when($lotId !== null, fn ($q) => $q->where('lot_id', $lotId))
            ->sum('qty');
    }

    /** Jumlah yang sudah dipesan pelanggan tetapi belum dikirim. */
    public static function reserved(int $productId, ?int $warehouseId = null): float
    {
        return (float) DB::table('document_lines as l')->join('documents as d', 'd.id', '=', 'l.document_id')
            ->where('d.company_id', Tenant::id())->where('d.type', 'pesanan_jual')->where('d.status', 'terbuka')
            ->when($warehouseId, fn ($q) => $q->where('d.warehouse_id', $warehouseId))
            ->where('l.product_id', $productId)
            ->sum(DB::raw('(l.qty - l.qty_done) * l.factor'));
    }

    /** Jumlah yang sudah dipesan ke pemasok atau sedang diproduksi. */
    public static function incoming(int $productId): float
    {
        $buy = DB::table('document_lines as l')->join('documents as d', 'd.id', '=', 'l.document_id')
            ->where('d.company_id', Tenant::id())->where('d.type', 'pesanan_beli')->where('d.status', 'terbuka')
            ->where('l.product_id', $productId)->sum(DB::raw('(l.qty - l.qty_done) * l.factor'));
        $make = DB::table('production_orders')->where('company_id', Tenant::id())->whereIn('status', ['direncanakan', 'berjalan'])
            ->where('product_id', $productId)->sum(DB::raw('qty - qty_produced'));

        return (float) $buy + (float) $make;
    }

    /** Proses mutasi, penyesuaian, atau opname. */
    public static function postEntry(StockEntry $entry): void
    {
        Once::run($entry, function () use ($entry) {
            if ($entry->status !== 'draft') {
                throw new BizException('Transaksi stok ini sudah diproses.');
            }
            if ($entry->lines()->count() === 0) {
                throw new BizException('Isi dulu barangnya.');
            }
            Ledger::assertOpen($entry->date);
            DB::transaction(function () use ($entry) {
                $journal = [];
                foreach ($entry->lines()->with('product')->get() as $line) {
                    $product = $line->product ?? throw new BizException('Ada baris tanpa produk.');
                    $opt = [
                        'date' => $entry->date, 'source' => $entry, 'kind' => $entry->type, 'location_id' => $line->location_id,
                        'lot_number' => $line->lot_number, 'expired_at' => $line->expired_at, 'description' => $entry->reason ?: $entry->number,
                    ];
                    if ($entry->type === 'transfer') {
                        if (! $entry->to_warehouse_id) {
                            throw new BizException('Pilih gudang tujuan.');
                        }
                        static::transfer($product, $entry->warehouse_id, $entry->to_warehouse_id, $line->qty, ['to_location_id' => $line->to_location_id] + $opt);

                        continue;
                    }
                    $delta = match ($entry->type) {
                        'masuk' => (float) $line->qty,
                        'keluar' => -(float) $line->qty,
                        'opname' => round($line->qty - static::countBase($entry, $line), 4),
                    };
                    if ($entry->type === 'opname') {
                        $line->update(['system_qty' => round($line->qty - $delta, 4)]);
                    }
                    $value = $delta > 0
                        ? static::in($product, $entry->warehouse_id, $delta, $line->unit_cost ?? $product->cost, $opt)
                        : -static::out($product, $entry->warehouse_id, -$delta, $opt);
                    $line->update(['unit_cost' => $delta ? abs($value / $delta) : $product->cost]);
                    $inventory = static::inventoryAccount($product);
                    $journal[$inventory] = ($journal[$inventory] ?? 0) + $value;
                }
                $net = array_sum($journal);
                $lines = array_map(fn ($id, $v) => [$id, $v, 0], array_keys($journal), $journal);
                $lines[] = [$entry->account_id ?: 'selisih_stok', 0, $net];
                $posted = Ledger::post(['date' => $entry->date, 'type' => 'stok', 'description' => 'Penyesuaian stok '.$entry->number], $lines, $entry);
                $entry->update(['status' => 'selesai', 'journal_id' => $posted?->id]);
            });
        });
    }

    protected static function countBase(StockEntry $entry, $line): float
    {
        $lotId = $line->lot_number ? (Lot::where('product_id', $line->product_id)->where('number', $line->lot_number)->value('id') ?? -1) : null;

        return static::onHand($line->product_id, $entry->warehouse_id, $line->location_id, $lotId);
    }

    public static function inventoryAccount(Product $product): int
    {
        return $product->category?->inventory_account_id ?: Ledger::account('persediaan')->id;
    }

    protected static function lock(Product $product): Product
    {
        return Product::withoutGlobalScopes()->lockForUpdate()->findOrFail($product->id);
    }

    /** Lot/nomor seri untuk barang yang dilacak. */
    protected static function lotFor(Product $product, array $opt, bool $create, float $qty): ?Lot
    {
        if ($product->tracking === 'tidak') {
            return null;
        }
        $number = trim((string) ($opt['lot_number'] ?? ''));
        if ($number === '') {
            throw new BizException('Isi nomor '.($product->tracking === 'seri' ? 'seri' : 'lot')." untuk {$product->name}.");
        }
        if ($product->tracking === 'seri' && $qty != 1.0) {
            throw new BizException("{$product->name} memakai nomor seri, jadi jumlah tiap baris harus 1.");
        }
        $lot = Lot::firstOrCreate(
            ['product_id' => $product->id, 'number' => $number, 'company_id' => $product->company_id],
            ['kind' => $product->tracking, 'expired_at' => $opt['expired_at'] ?? null, 'partner_id' => $opt['partner_id'] ?? null],
        );
        if ($product->tracking === 'seri' && ! $lot->wasRecentlyCreated && static::onHand($product->id, null, null, $lot->id) > 0) {
            throw new BizException("Nomor seri $number sudah ada di stok.");
        }

        return $lot;
    }

    /** Pilih rak dan lot yang diambil: lot tertentu bila disebut, selain itu yang paling dulu kedaluwarsa. */
    protected static function pick(Product $product, int $warehouseId, float $qty, array $opt, bool $negative): array
    {
        $query = StockBalance::query()->leftJoin('lots', 'lots.id', '=', 'stock_balances.lot_id')
            ->where('stock_balances.product_id', $product->id)->where('stock_balances.warehouse_id', $warehouseId)
            ->where('stock_balances.qty', '>', 0)->select('stock_balances.*', 'lots.expired_at as lot_expired');
        if (! empty($opt['location_id'])) {
            $query->where('stock_balances.location_id', $opt['location_id']);
        }
        if (! empty($opt['lot_number'])) {
            $query->where('lots.number', $opt['lot_number']);
        }
        $rows = $query->get()->sortBy(fn ($r) => [$r->lot_expired ?? '9999', $r->lot_id, $r->location_id])->values();
        $picks = [];
        $need = $qty;
        foreach ($rows as $row) {
            if ($need <= 0.00001) {
                break;
            }
            $take = min($need, $row->qty);
            $picks[] = [$row->location_id, $row->lot_id, round($take, 4)];
            $need = round($need - $take, 4);
        }
        if ($need > 0.00001) {
            if (! $negative || $product->tracking !== 'tidak') {
                $warehouse = Warehouse::find($warehouseId)?->name;
                throw new BizException("Stok {$product->name} di $warehouse tidak cukup: perlu ".Rp::n($qty, 4).', tersedia '.Rp::n($qty - $need, 4).'.');
            }
            $picks[] = [$opt['location_id'] ?? 0, 0, $need];
        }

        return $picks;
    }

    /** Nilai pokok yang keluar; FIFO menghabiskan lapisan masuk paling lama. */
    protected static function consume(Product $p, float $qty, int $lotId, ?Model $from = null, ?float $forced = null): float
    {
        $layers = StockMove::where('product_id', $p->id)->where('remaining_qty', '>', 0)
            ->when($from, fn ($q) => $q->orderByRaw('CASE WHEN source_type = ? AND source_id = ? THEN 0 ELSE 1 END', [$from::class, $from->getKey()]))
            ->when($lotId, fn ($q) => $q->orderByRaw('CASE WHEN lot_id = ? THEN 0 ELSE 1 END', [$lotId]))
            ->orderBy('date')->orderBy('id')->get();
        $need = $qty;
        $fifo = 0.0;
        foreach ($layers as $layer) {
            if ($need <= 0.00001) {
                break;
            }
            $take = min($need, $layer->remaining_qty);
            $value = $take >= $layer->remaining_qty - 0.00001 ? $layer->remaining_value : round($layer->remaining_value * $take / $layer->remaining_qty, 2);
            $layer->remaining_qty = round($layer->remaining_qty - $take, 4);
            $layer->remaining_value = round($layer->remaining_value - $value, 2);
            $layer->saveQuietly();
            $fifo += $value;
            $need = round($need - $take, 4);
        }
        // Stok habis: seluruh nilai tersisa ikut keluar, supaya tidak ada sisa sen.
        if ($p->qty_on_hand > 0 && abs($p->qty_on_hand - $qty) < 0.0001) {
            return (float) $p->stock_value;
        }
        if ($p->valuation === 'fifo') {
            return round($fifo + max(0, $need) * $p->cost, 2);
        }
        if ($forced !== null) {
            return min($forced, max(0, (float) $p->stock_value));
        }

        return round($qty * $p->cost, 2);
    }

    protected static function move(Product $p, int $warehouseId, float $qty, float $cost, float $value, Lot|int|null $lot, array $opt, bool $layer, ?float $keep = null): void
    {
        // Sebagian barang masuk bisa langsung menutup stok minus, jadi tidak ikut menjadi lapisan.
        $keep ??= $qty;
        $lotId = $lot instanceof Lot ? $lot->id : $lot;
        $source = $opt['source'] ?? null;
        StockMove::create([
            'company_id' => $p->company_id, 'date' => $opt['date'] ?? now(), 'product_id' => $p->id, 'warehouse_id' => $warehouseId,
            'location_id' => $opt['location_id'] ?? null, 'lot_id' => $lotId, 'qty' => $qty, 'unit_cost' => round($cost, 6), 'value' => $value,
            'remaining_qty' => $layer ? $keep : 0, 'remaining_value' => $layer && $qty > 0 ? round($value * $keep / $qty, 2) : 0,
            'source_type' => $source instanceof Model ? $source::class : null, 'source_id' => $source instanceof Model ? $source->getKey() : null,
            'kind' => $opt['kind'] ?? null, 'description' => mb_substr((string) ($opt['description'] ?? ''), 0, 250) ?: null,
        ]);
        $key = ['company_id' => $p->company_id, 'product_id' => $p->id, 'warehouse_id' => $warehouseId, 'location_id' => $opt['location_id'] ?? 0, 'lot_id' => $lotId ?? 0];
        $balance = StockBalance::withoutGlobalScopes()->firstOrNew($key);
        $balance->qty = round(($balance->qty ?? 0) + $qty, 4);
        $balance->save();
    }

    /** Tambah nilai (biaya masuk) ke stok yang ada tanpa mengubah jumlah. Mengembalikan bagian yang diserap stok. */
    public static function revalue(Product $product, float $value, float $basisQty, Model $source, mixed $date): float
    {
        $p = static::lock($product);
        if ($p->qty_on_hand <= 0) {
            return 0;
        }
        $absorbed = round($value * min(1, $p->qty_on_hand / max($basisQty, 0.0001)), 2);
        $p->stock_value = round($p->stock_value + $absorbed, 2);
        $p->cost = round($p->stock_value / $p->qty_on_hand, 6);
        $p->saveQuietly();
        $layer = StockMove::where('product_id', $p->id)->where('remaining_qty', '>', 0)->orderByDesc('date')->orderByDesc('id')->first();
        if ($layer) {
            $layer->remaining_value = round($layer->remaining_value + $absorbed, 2);
            $layer->saveQuietly();
        }

        return $absorbed;
    }

    public static function defaultWarehouse(): ?int
    {
        return Tenant::setting('stock.default_warehouse') ?: Warehouse::where('kind', 'normal')->where('is_active', true)->orderBy('id')->value('id');
    }

    public static function locationOptions(?int $warehouseId): array
    {
        return $warehouseId ? Location::where('warehouse_id', $warehouseId)->orderBy('code')->pluck('code', 'id')->all() : [];
    }
}
