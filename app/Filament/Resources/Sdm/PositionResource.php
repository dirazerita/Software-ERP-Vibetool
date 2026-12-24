<?php

namespace App\Filament\Resources\Sdm;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Position;

class PositionResource extends ErpResource
{
    protected static ?string $model = Position::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-briefcase';

    public static ?string $module = 'sdm';

    public static ?string $cluster_ = 'Karyawan';

    public static int $order = 12;

    public static array $names = ['Jabatan', 'Jabatan'];

    public static function fields(): array
    {
        return [
            F::text('name', 'Nama')->req()->search(),
            F::rel('department_id', 'Departemen', 'department')->filter(),
            F::num('level', 'Tingkat')->default(1),
            F::area('description', 'Uraian tugas'),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManagePosition::route('/'),
        ];
    }
}
