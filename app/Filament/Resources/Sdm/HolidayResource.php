<?php

namespace App\Filament\Resources\Sdm;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Holiday;

class HolidayResource extends ErpResource
{
    protected static ?string $model = Holiday::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calendar';

    public static ?string $module = 'sdm';

    public static ?string $cluster_ = 'Waktu kerja';

    public static int $order = 22;

    public static array $names = ['Hari libur', 'Hari libur'];

    public static bool $importable = true;

    public static function fields(): array
    {
        return [
            F::date('date', 'Tanggal')->req()->filter(),
            F::text('name', 'Nama')->req()->search(),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageHoliday::route('/'),
        ];
    }
}
