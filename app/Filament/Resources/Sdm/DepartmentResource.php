<?php

namespace App\Filament\Resources\Sdm;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Department;

class DepartmentResource extends ErpResource
{
    protected static ?string $model = Department::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-office';

    public static ?string $module = 'sdm';

    public static ?string $cluster_ = 'Karyawan';

    public static int $order = 11;

    public static array $names = ['Departemen', 'Departemen'];

    public static function fields(): array
    {
        return [
            F::text('code', 'Kode'),
            F::text('name', 'Nama')->req()->search(),
            F::rel('parent_id', 'Induk', 'parent'),
            F::rel('manager_id', 'Kepala', 'manager'),
            F::rel('cost_center_id', 'Pusat biaya', 'costCenter'),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageDepartment::route('/'),
        ];
    }
}
