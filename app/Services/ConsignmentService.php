<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\Consignment;
use App\Models\ConsignmentLine;
use App\Models\Document;
use App\Models\Partner;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockMove;
use App\Models\Warehouse;
use App\Support\Once;
use App\Support\Rp;
use Illuminate\Support\Collection;

/**
 * Titip jual dua arah. Barang kita di toko mitra tetap milik kita sampai mitra melaporkan penjualannya.
 * Barang titipan mitra tidak bernilai di neraca kita; hutangnya baru timbul saat hasil penjualannya disetor.
 */
class ConsignmentService
{
    public const KINDS = [
        'kirim' => 'Kirim ke toko mitra', 'tarik' => 'Tarik dari toko mitra', 'laku' => 'Laporan penjualan mitra',
        'terima' => 'Terima titipan mitra', 'retur' => 'Kembalikan titipan', 'setor' => 'Setor hasil titipan',
    ];

    /** Gudang bayangan untuk barang kita yang ada di toko mitra. */
    public static function warehouse(Partner $p): Warehouse
    {
        return Warehouse::firstOrCreate(['kind' => 'konsinyasi', 'partner_id' => $p->id], ['code' => 'KONS-'.$p->code, 'name' => 'Konsinyasi '.$p->name, 'address' => $p->address]);
    }

    public static function post(Consignment $c): string
    {
        return Once::run($c, function () use ($c) {
            if ($c->status !== 'draft') {
                throw new BizException('Konsinyasi ini sudah diproses.');
            }
            $lines = $c->lines()->with('product.category')->where('qty', '>', 0)->get();
            if ($lines->isEmpty()) {
                throw new BizException('Isi dulu barangnya.');
            }
            Ledger::assertOpen($c->date);
            $store = in_array($c->kind, ['kirim', 'tarik', 'laku'], true) ? static::warehouse($c->partner)->id : null;
            $ours = $c->warehouse_id ?: StockService::defaultWarehouse();
            foreach ($lines as $l) {
                $theirs = $l->product->consignor_id;
                if ($store && $theirs) {
                    throw new BizException("{$l->product->name} adalah barang titipan mitra lain.");
                }
                if (! $store && $theirs && (int) $theirs !== (int) $c->partner_id) {
                    throw new BizException("{$l->product->name} dititipkan mitra lain. Buat produk terpisah untuk tiap penitip.");
                }
                $opt = ['date' => $c->date, 'source' => $c, 'kind' => 'titip', 'description' => $c->number, 'lot_number' => $l->lot_number, 'partner_id' => $c->partner_id];
                match ($c->kind) {
                    'kirim' => StockService::transfer($l->product, $ours, $store, $l->qty, $opt),
                    'tarik' => StockService::transfer($l->product, $store, $ours, $l->qty, $opt),
                    'terima' => static::accept($c, $l, $ours, $opt),
                    'retur' => StockService::out($l->product, $ours, $l->qty, $opt),
                    default => null,
                };
            }
            $doc = match ($c->kind) {
                'laku' => static::invoice($c, $lines, $store),
                'setor' => static::bill($c, $lines),
                default => null,
            };
            $c->update(['status' => 'selesai', 'document_id' => $doc?->id]);

            return $doc ? DocumentService::label($doc->type).' '.$doc->number.' dibuat.' : 'Stok konsinyasi diperbarui.';
        });
    }

    protected static function accept(Consignment $c, ConsignmentLine $l, int $warehouse, array $opt): void
    {
        $p = $l->product;
        if (! $p->consignor_id) {
            if (abs($p->qty_on_hand) > 0.0001 || $p->stock_value > 0) {
                throw new BizException("{$p->name} sudah punya stok milik sendiri. Pakai produk terpisah untuk barang titipan.");
            }
            $p->update(['consignor_id' => $c->partner_id]);
        }
        StockService::in($p, $warehouse, $l->qty, 0, $opt);
    }

    protected static function invoice(Consignment $c, Collection $lines, int $store): Document
    {
        return DocumentService::submit(DocumentService::create('faktur_jual', [
            'partner_id' => $c->partner_id, 'date' => $c->date, 'warehouse_id' => $store, 'update_stock' => true, 'channel' => 'konsinyasi', 'reference' => $c->number, 'notes' => $c->notes,
        ], $lines->map(fn ($l) => ['product_id' => $l->product_id, 'qty' => $l->qty, 'lot_number' => $l->lot_number, 'price' => $l->price ?? $l->product->sale_price, 'discount' => $c->commission])->all()));
    }

    protected static function bill(Consignment $c, Collection $lines): Document
    {
        foreach ($lines as $l) {
            $open = static::unsettled($c->partner_id)[$l->product_id] ?? 0;
            if ($l->qty > $open + 0.0001) {
                throw new BizException("{$l->product->name} yang terjual dan belum disetor hanya ".Rp::n(max(0, $open), 4).'.');
            }
            if ($l->price === null) {
                throw new BizException("Isi harga setor {$l->product->name}.");
            }
        }
        $c->partner->is_vendor || $c->partner->update(['is_vendor' => true]);

        return DocumentService::submit(DocumentService::create('faktur_beli', [
            'partner_id' => $c->partner_id, 'date' => $c->date, 'reference' => $c->number, 'notes' => $c->notes, 'meta' => ['konsinyasi' => $c->id],
        ], $lines->map(fn ($l) => ['description' => 'Titipan terjual: '.$l->product->name, 'qty' => $l->qty, 'unit_id' => $l->product->unit_id, 'price' => $l->price, 'account_id' => $l->product->category?->cogs_account_id ?: Ledger::account('hpp')->id])->all()));
    }

    /** Barang titipan yang sudah terjual tetapi hasilnya belum disetor. @return array<int, float> id produk => jumlah */
    public static function unsettled(int $partnerId): array
    {
        $ids = Product::where('consignor_id', $partnerId)->pluck('id');
        $sold = StockMove::whereIn('product_id', $ids)->whereIn('kind', ['kirim', 'retur_jual', 'batal'])->groupBy('product_id')->selectRaw('product_id, SUM(qty) as q')->pluck('q', 'product_id');
        $paid = ConsignmentLine::whereIn('product_id', $ids)->whereHas('consignment', fn ($q) => $q->where('kind', 'setor')->where('status', 'selesai'))->groupBy('product_id')->selectRaw('product_id, SUM(qty) as q')->pluck('q', 'product_id');

        return $sold->map(fn ($q, $id) => round(-$q - ($paid[$id] ?? 0), 4))->filter(fn ($q) => $q > 0.0001)->all();
    }

    /** Isi laporan setor dari penjualan yang sudah tercatat. */
    public static function fill(Consignment $c): void
    {
        $open = static::unsettled($c->partner_id);
        if (! $open) {
            throw new BizException('Belum ada barang titipan yang terjual.');
        }
        $price = $c->lines()->pluck('price', 'product_id');
        $c->lines()->delete();
        foreach ($open as $id => $qty) {
            $last = ConsignmentLine::where('product_id', $id)->whereNotNull('price')->whereHas('consignment', fn ($q) => $q->whereIn('kind', ['terima', 'setor'])->where('status', 'selesai'))->latest('id')->value('price');
            $c->lines()->create(['product_id' => $id, 'qty' => $qty, 'price' => $price[$id] ?? $last]);
        }
    }

    public static function cancel(Consignment $c): void
    {
        Once::run($c, function () use ($c) {
            if ($c->status === 'selesai') {
                if ($c->document) {
                    DocumentService::cancel($c->document, 'Pembatalan '.$c->number);
                }
                $store = in_array($c->kind, ['kirim', 'tarik'], true) ? static::warehouse($c->partner)->id : null;
                $ours = $c->warehouse_id ?: StockService::defaultWarehouse();
                foreach ($c->lines()->with('product')->get() as $l) {
                    $opt = ['date' => now(), 'source' => $c, 'kind' => 'titip', 'description' => 'Batal '.$c->number, 'lot_number' => $l->lot_number];
                    match ($c->kind) {
                        'kirim' => StockService::transfer($l->product, $store, $ours, $l->qty, $opt),
                        'tarik' => StockService::transfer($l->product, $ours, $store, $l->qty, $opt),
                        'terima' => StockService::out($l->product, $ours, $l->qty, $opt),
                        'retur' => StockService::in($l->product, $ours, $l->qty, 0, $opt),
                        default => null,
                    };
                }
            }
            $c->update(['status' => 'batal']);
        });
    }

    /** Barang kita di toko mitra. */
    public static function atPartners(): array
    {
        return StockBalance::with('product', 'warehouse.partner')->whereIn('warehouse_id', Warehouse::where('kind', 'konsinyasi')->pluck('id'))->where('qty', '!=', 0)->get()
            ->groupBy(fn ($b) => $b->warehouse_id.'-'.$b->product_id)->map(fn ($g) => ['mitra' => $g[0]->warehouse->partner?->name, 'produk' => $g[0]->product?->name, 'qty' => round($g->sum('qty'), 4), 'nilai' => round($g->sum('qty') * (float) $g[0]->product?->cost, 2), 'jual' => round($g->sum('qty') * (float) $g[0]->product?->sale_price, 2)])->values()->all();
    }

    /** Barang titipan mitra di toko kita. */
    public static function received(): array
    {
        $out = [];
        foreach (Product::with('consignor')->whereNotNull('consignor_id')->orderBy('name')->get() as $p) {
            $open = static::unsettled($p->consignor_id)[$p->id] ?? 0;
            $price = (float) ConsignmentLine::where('product_id', $p->id)->whereNotNull('price')->latest('id')->value('price');
            $out[] = ['mitra' => $p->consignor?->name, 'produk' => $p->name, 'stok' => (float) $p->qty_on_hand, 'belum' => $open, 'hutang' => round($open * $price, 2)];
        }

        return $out;
    }
}
