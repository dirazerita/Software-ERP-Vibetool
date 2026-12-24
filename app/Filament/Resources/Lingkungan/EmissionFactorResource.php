<?php

namespace App\Filament\Resources\Lingkungan;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\EmissionFactor;
use App\Services\CarbonService;
use App\Support\Perm;
use Filament\Forms\Components\Select;

class EmissionFactorResource extends ErpResource
{
    protected static ?string $model = EmissionFactor::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-beaker';

    public static ?string $module = 'lingkungan';

    public static ?string $cluster_ = 'Emisi karbon';

    public static int $order = 12;

    public static array $names = ['Faktor emisi', 'Faktor emisi'];

    public static bool $importable = true;

    public static function fields(): array
    {
        return [
            F::text('code', 'Kode')->req()->search(),
            F::text('name', 'Nama')->req()->search(),
            F::select('scope', 'Cakupan', CarbonService::SCOPES)->req()->filter(),
            F::select('category', 'Kategori', CarbonService::CATEGORIES)->req()->filter(),
            F::text('unit', 'Satuan')->req(),
            F::num('factor', 'kg CO2e per satuan')->req(),
            F::text('source', 'Sumber')->help('Dokumen asal angka ini, supaya bisa diperiksa auditor.'),
            F::bool('is_active', 'Aktif')->default(true),
        ];
    }

    public static function headerActions(): array
    {
        return [Act::make('umum', 'Isi faktor umum Indonesia', 'heroicon-m-sparkles', fn (array $data) => CarbonService::seed($data['jaringan']).' faktor ditambahkan.', null, 'primary', [Select::make('jaringan')->label('Jaringan listrik')->options(CarbonService::gridNames())->default('jamali')->required()])->visible(fn () => Perm::can('lingkungan', 'buat'))];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageEmissionFactor::route('/'),
        ];
    }
}
