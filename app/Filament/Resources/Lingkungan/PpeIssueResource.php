<?php

namespace App\Filament\Resources\Lingkungan;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\PpeIssue;

class PpeIssueResource extends ErpResource
{
    protected static ?string $model = PpeIssue::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-shield-check';

    public static ?string $module = 'lingkungan';

    public static ?string $cluster_ = 'Keselamatan kerja';

    public static int $order = 34;

    public static array $names = ['Alat pelindung diri', 'Alat pelindung diri'];

    public static function fields(): array
    {
        return [
            F::date('date', 'Tanggal')->req()->default(fn () => now()),
            F::rel('employee_id', 'Karyawan', 'employee')->req()->filter()->search(),
            F::text('item', 'Alat')->req()->search()->help('Misalnya helm, sepatu, atau sarung tangan.'),
            F::num('qty', 'Jumlah')->default(1),
            F::text('size', 'Ukuran badan')->form(),
            F::date('expires_at', 'Ganti sebelum')->filter(),
            F::date('returned_at', 'Dikembalikan')->form(),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManagePpeIssue::route('/'),
        ];
    }
}
