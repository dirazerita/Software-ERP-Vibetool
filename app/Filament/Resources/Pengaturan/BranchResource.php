<?php

namespace App\Filament\Resources\Pengaturan;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Branch;

class BranchResource extends ErpResource
{
    protected static ?string $model = Branch::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-office';

    public static ?string $module = 'pengaturan';

    public static ?string $cluster_ = 'Organisasi';

    public static int $order = 20;

    public static array $names = ['Cabang', 'Cabang'];

    public static function fields(): array
    {
        return [
            F::text('code', 'Kode')->req(),
            F::text('name', 'Nama')->req()->search(),
            F::text('phone', 'Telepon'),
            F::area('address', 'Alamat'),
            F::bool('is_active', 'Aktif')->default(true),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageBranch::route('/'),
        ];
    }
}
