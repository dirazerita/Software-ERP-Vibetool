<?php

namespace App\Filament\Resources\Pos;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\LoyaltyEntry;

class LoyaltyEntryResource extends ErpResource
{
    protected static ?string $model = LoyaltyEntry::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-star';

    public static ?string $module = 'pos';

    public static ?string $cluster_ = 'Kasir';

    public static int $order = 30;

    public static array $names = ['Mutasi poin', 'Loyalti'];

    public static bool $editable = false;

    public static function fields(): array
    {
        return [
            F::datetime('created_at', 'Waktu')->filter(),
            F::rel('partner_id', 'Pelanggan', 'partner')->filter()->search(),
            F::num('points', 'Poin'),
            F::text('description', 'Keterangan'),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageLoyaltyEntry::route('/'),
        ];
    }
}
