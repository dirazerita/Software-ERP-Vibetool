<?php

namespace App\Services;

use App\Models\Currency;
use App\Models\CurrencyRate;
use App\Models\Partner;
use App\Models\PriceListItem;
use App\Models\Product;
use App\Models\Promotion;
use Carbon\Carbon;

class PriceService
{
    /** Harga jual untuk satu produk: daftar harga pelanggan, harga bertingkat, lalu harga normal. */
    public static function price(Product $product, ?Partner $partner = null, float $qty = 1, mixed $date = null): array
    {
        $date = Carbon::parse($date ?? now())->format('Y-m-d');
        $price = (float) $product->sale_price;
        $discount = 0.0;
        $list = $partner?->priceList;
        if ($list && $list->is_active
            && (! $list->starts_at || $list->starts_at->format('Y-m-d') <= $date)
            && (! $list->ends_at || $list->ends_at->format('Y-m-d') >= $date)) {
            $item = PriceListItem::where('price_list_id', $list->id)->where('product_id', $product->id)
                ->where('min_qty', '<=', $qty)->orderByDesc('min_qty')->first();
            if ($item) {
                $price = (float) ($item->price ?? $price);
                $discount = (float) $item->discount;
            } elseif ($list->percent) {
                $price = round($price * (1 + $list->percent / 100), 2);
            }
        }

        return ['price' => $price, 'discount' => $discount];
    }

    /**
     * Terapkan promo aktif ke keranjang.
     * $lines: [['product' => Product, 'qty' => .., 'price' => ..], ...]
     * Hasil: potongan total, nama promo, dan barang gratis.
     */
    public static function promo(array $lines, string $channel = 'semua', ?string $code = null): array
    {
        $today = now()->format('Y-m-d');
        $subtotal = array_sum(array_map(fn ($l) => $l['qty'] * $l['price'], $lines));
        $discount = 0.0;
        $names = [];
        $free = [];
        $used = [];
        $promos = Promotion::where('is_active', true)->whereIn('channel', ['semua', $channel])
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $today))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $today))->get();
        foreach ($promos as $promo) {
            if ($promo->code && strcasecmp($promo->code, (string) $code) !== 0) {
                continue;
            }
            $match = array_filter($lines, fn ($l) => (! $promo->product_id || $promo->product_id == $l['product']->id)
                && (! $promo->category_id || $promo->category_id == $l['product']->category_id));
            $qty = array_sum(array_column($match, 'qty'));
            $amount = array_sum(array_map(fn ($l) => $l['qty'] * $l['price'], $match));
            if (! $match || $qty < $promo->min_qty || $subtotal < $promo->min_amount) {
                continue;
            }
            $cut = match ($promo->kind) {
                'persen' => round($amount * $promo->value / 100, 2),
                'nominal' => min($amount, (float) $promo->value),
                default => 0.0,
            };
            if ($promo->kind === 'gratis' && $promo->free_product_id) {
                $times = $promo->min_qty > 0 ? floor($qty / $promo->min_qty) : 1;
                $free[] = ['product_id' => $promo->free_product_id, 'qty' => $times * max(1, $promo->free_qty)];
            } elseif ($cut <= 0) {
                continue;
            }
            $discount += $cut;
            $names[] = $promo->name;
            $used[] = $promo->id;
        }

        return ['discount' => min($subtotal, $discount), 'names' => $names, 'free' => $free, 'ids' => $used];
    }

    /** Kurs ke mata uang dasar pada tanggal tertentu. */
    public static function rate(string $currency, mixed $date = null): float
    {
        if ($currency === 'IDR') {
            return 1.0;
        }

        return (float) (CurrencyRate::where('currency', $currency)->where('date', '<=', Carbon::parse($date ?? now())->format('Y-m-d'))
            ->orderByDesc('date')->value('rate') ?? 1);
    }

    public static function currencyOptions(): array
    {
        return Currency::orderBy('code')->pluck('code', 'code')->all();
    }
}
