<?php

namespace App\Filament\Resources\Lingkungan;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\EmissionTarget;

class EmissionTargetResource extends ErpResource
{
    protected static ?string $model = EmissionTarget::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-flag';

    public static ?string $module = 'lingkungan';

    public static ?string $cluster_ = 'Emisi karbon';

    public static int $order = 13;

    public static array $names = ['Target emisi', 'Target emisi'];

    public static function fields(): array
    {
        return [
            F::num('year', 'Tahun')->req(),
            F::num('co2e', 'Batas emisi (ton CO2e)')->req(),
            F::area('notes', 'Catatan'),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageEmissionTarget::route('/'),
        ];
    }
}
