<?php

namespace App\Filament\Resources\Lingkungan;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\SafetyInspection;
use App\Services\SafetyService;

class SafetyInspectionResource extends ErpResource
{
    protected static ?string $model = SafetyInspection::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-magnifying-glass';

    public static ?string $module = 'lingkungan';

    public static ?string $cluster_ = 'Keselamatan kerja';

    public static int $order = 33;

    public static array $names = ['Inspeksi K3', 'Inspeksi K3'];

    public static function fields(): array
    {
        return [
            F::text('number', 'Nomor')->search()->list(),
            F::date('date', 'Tanggal')->req()->default(fn () => now())->filter(),
            F::text('place', 'Tempat')->req()->search(),
            F::rel('employee_id', 'Pemeriksa', 'employee')->filter(),
            F::num('score', 'Sesuai (%)')->list(),
            F::json('items', 'Yang diperiksa', [F::text('nama', 'Butir')->req(), F::select('hasil', 'Hasil', ['sesuai' => 'Sesuai', 'tidak' => 'Tidak sesuai', 'na' => 'Tidak berlaku'])->req()->default('sesuai'), F::text('ket', 'Keterangan')])->default(fn () => SafetyService::checklist()),
            F::area('notes', 'Catatan'),
        ];
    }

    public static function saving(array $data): array
    {
        return SafetyService::inspect($data);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSafetyInspection::route('/'),
            'create' => Pages\CreateSafetyInspection::route('/baru'),
            'view' => Pages\ViewSafetyInspection::route('/{record}'),
            'edit' => Pages\EditSafetyInspection::route('/{record}/ubah'),
        ];
    }
}
