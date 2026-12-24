<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\Product;

class ProductService
{
    /** Buat semua gabungan varian dari satu produk induk. $attributes: [['nama' => 'Ukuran', 'nilai' => ['S','M']], ...] */
    public static function variants(Product $parent, array $attributes): int
    {
        $sets = [[]];
        foreach ($attributes as $a) {
            $next = [];
            foreach ($sets as $set) {
                foreach ($a['nilai'] as $value) {
                    $next[] = $set + [$a['nama'] => $value];
                }
            }
            $sets = $next;
        }
        if (count($sets) > 200) {
            throw new BizException('Terlalu banyak gabungan (lebih dari 200). Kurangi pilihannya.');
        }
        $existing = Product::where('parent_id', $parent->id)->get()->map(fn ($p) => json_encode($p->variant ?? []))->all();
        $count = 0;
        foreach ($sets as $set) {
            if (in_array(json_encode($set), $existing, true)) {
                continue;
            }
            $copy = $parent->replicate(['sku', 'barcode', 'qty_on_hand', 'stock_value', 'cost']);
            $suffix = implode('-', array_map(fn ($v) => strtoupper(mb_substr(preg_replace('/\W+/', '', $v), 0, 5)), $set));
            $sku = $parent->sku.'-'.$suffix;
            $copy->fill(['parent_id' => $parent->id, 'name' => $parent->name.' '.implode(' ', $set), 'sku' => Product::where('sku', $sku)->exists() ? null : $sku, 'variant' => $set])->save();
            $count++;
        }

        return $count;
    }

    public static function options(): array
    {
        return Product::where('is_active', true)->where('type', 'stok')->orderBy('name')->limit(1000)->get()->mapWithKeys(fn ($p) => [$p->id => $p->sku.' · '.$p->name])->all();
    }

    public static function find(string $code): ?Product
    {
        $code = trim($code);

        return Product::where('is_active', true)->where(fn ($q) => $q->where('barcode', $code)->orWhere('sku', $code))->first()
            ?? Product::where('is_active', true)->whereHas('units', fn ($q) => $q->where('barcode', $code))->first();
    }
}
