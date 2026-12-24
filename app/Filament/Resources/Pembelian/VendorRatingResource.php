<?php

namespace App\Filament\Resources\Pembelian;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\VendorRating;

class VendorRatingResource extends ErpResource
{
    protected static ?string $model = VendorRating::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-star';

    public static ?string $module = 'pembelian';

    public static ?string $cluster_ = 'Data master';

    public static int $order = 61;

    public static array $names = ['Penilaian', 'Penilaian pemasok'];

    public static function fields(): array
    {
        return [
            F::rel('partner_id', 'Pemasok', 'partner', 'name', fn ($q) => $q->where('is_vendor', true))->req()->filter()->search(),
            F::date('date', 'Tanggal')->req()->default(fn () => now()),
            F::num('quality', 'Mutu (1-10)')->req()->default(8)->tune(fn ($c) => $c->minValue(1)->maxValue(10)),
            F::num('delivery', 'Ketepatan (1-10)')->req()->default(8)->tune(fn ($c) => $c->minValue(1)->maxValue(10)),
            F::num('price', 'Harga (1-10)')->req()->default(8)->tune(fn ($c) => $c->minValue(1)->maxValue(10)),
            F::num('service', 'Layanan (1-10)')->req()->default(8)->tune(fn ($c) => $c->minValue(1)->maxValue(10)),
            F::area('notes', 'Catatan'),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageVendorRating::route('/'),
        ];
    }
}
