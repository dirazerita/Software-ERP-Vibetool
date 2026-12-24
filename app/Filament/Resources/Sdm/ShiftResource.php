<?php

namespace App\Filament\Resources\Sdm;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Shift;

class ShiftResource extends ErpResource
{
    protected static ?string $model = Shift::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-sun';

    public static ?string $module = 'sdm';

    public static ?string $cluster_ = 'Waktu kerja';

    public static int $order = 21;

    public static array $names = ['Shift', 'Shift kerja'];

    public static function fields(): array
    {
        return [
            F::text('name', 'Nama')->req(),
            F::time('starts', 'Masuk')->req()->default('08:00'),
            F::time('ends', 'Pulang')->req()->default('17:00'),
            F::num('tolerance_minutes', 'Toleransi telat (menit)')->default(10),
            F::num('break_minutes', 'Istirahat (menit)')->default(60),
            F::bool('is_night', 'Lewat tengah malam'),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageShift::route('/'),
        ];
    }
}
