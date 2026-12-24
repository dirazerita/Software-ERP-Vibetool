<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\Disassembly;
use App\Support\Once;
use Illuminate\Support\Collection;

/** Bongkar barang: satu produk keluar, komponennya masuk dengan nilai yang sama persis. */
class DisassemblyService
{
    /** Hasil bongkar mengikuti BOM aktif. */
    public static function fromBom(Disassembly $d): void
    {
        $bom = ProductionService::activeBom($d->product_id);
        foreach ($bom?->lines()->with('product')->get() ?? [] as $l) {
            $l->product?->type === 'stok' && $d->lines()->create(['product_id' => $l->product_id, 'qty' => round($l->qty * $d->qty / max($bom->qty, 0.0001), 4)]);
        }
    }

    /** Bagi nilai ke komponen: menurut porsi yang diisi, atau menurut harga pokok komponennya. */
    protected static function split(float $value, Collection $lines): array
    {
        $weights = $lines->sum('share') > 0 ? $lines->map(fn ($l) => (float) $l->share) : $lines->map(fn ($l) => $l->qty * (float) $l->product->cost);
        if ($weights->sum() <= 0) {
            $weights = $lines->map(fn () => 1.0);
        }
        $out = $weights->map(fn ($w) => round($value * $w / $weights->sum(), 2))->all();
        // Selisih pembulatan masuk ke baris terakhir supaya jumlahnya tepat.
        $out[array_key_last($out)] = round($out[array_key_last($out)] + $value - array_sum($out), 2);

        return $out;
    }

    public static function post(Disassembly $d): void
    {
        Once::run($d, function () use ($d) {
            if ($d->status !== 'draft') {
                throw new BizException('Pembongkaran ini sudah diproses.');
            }
            $lines = $d->lines()->with('product.category')->where('qty', '>', 0)->get()->values();
            if ($lines->isEmpty()) {
                throw new BizException('Isi dulu komponen hasil bongkarnya.');
            }
            if ($lines->contains(fn ($l) => $l->product_id === $d->product_id)) {
                throw new BizException('Komponennya tidak boleh barang yang sama.');
            }
            if ($lines->sum('share') > 0 && abs($lines->sum('share') - 100) > 0.01) {
                throw new BizException('Jumlah porsi nilai harus 100%.');
            }
            Ledger::assertOpen($d->date);
            $opt = ['date' => $d->date, 'source' => $d, 'kind' => 'bongkar', 'description' => $d->number];
            $value = StockService::out($d->product, $d->warehouse_id, $d->qty, $opt + ['lot_number' => $d->lot_number]);
            $journal = [[StockService::inventoryAccount($d->product), 0, $value]];
            foreach (static::split($value, $lines) as $i => $part) {
                $l = $lines[$i];
                StockService::in($l->product, $d->warehouse_id, $l->qty, $part / $l->qty, $opt + ['value' => $part, 'lot_number' => $l->lot_number]);
                $l->update(['value' => $part]);
                $journal[] = [StockService::inventoryAccount($l->product), $part, 0];
            }
            $d->update(['status' => 'selesai', 'cost' => $value, 'journal_id' => Ledger::post(['date' => $d->date, 'type' => 'stok', 'description' => 'Bongkar '.$d->product->name.' '.$d->number], $journal, $d)?->id]);
        });
    }

    public static function cancel(Disassembly $d): void
    {
        Once::run($d, function () use ($d) {
            if ($d->status === 'selesai') {
                $opt = ['date' => now(), 'source' => $d, 'kind' => 'bongkar', 'description' => 'Batal '.$d->number];
                $journal = [];
                $back = 0.0;
                foreach ($d->lines()->with('product.category')->get() as $l) {
                    $v = StockService::out($l->product, $d->warehouse_id, $l->qty, $opt + ['lot_number' => $l->lot_number, 'unit_cost' => $l->qty ? $l->value / $l->qty : 0, 'asal' => $d]);
                    $journal[] = [StockService::inventoryAccount($l->product), 0, $v];
                    $back += $v;
                }
                StockService::in($d->product, $d->warehouse_id, $d->qty, $d->cost / max($d->qty, 0.0001), $opt + ['value' => $d->cost, 'lot_number' => $d->lot_number]);
                $journal[] = [StockService::inventoryAccount($d->product), $d->cost, 0];
                $journal[] = ['selisih_stok', round($back - $d->cost, 2), 0];
                Ledger::post(['date' => now(), 'type' => 'stok', 'description' => 'Batal bongkar '.$d->number], $journal, $d);
            }
            $d->update(['status' => 'batal']);
        });
    }
}
