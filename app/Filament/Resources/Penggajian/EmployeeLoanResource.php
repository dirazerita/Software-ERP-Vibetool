<?php

namespace App\Filament\Resources\Penggajian;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Erp\Pick;
use App\Models\EmployeeLoan;
use App\Services\HrService;
use App\Support\Perm;
use Illuminate\Database\Eloquent\Model;

class EmployeeLoanResource extends ErpResource
{
    protected static ?string $model = EmployeeLoan::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-hand-raised';

    public static ?string $module = 'penggajian';

    public static ?string $cluster_ = 'Proses';

    public static int $order = 30;

    public static array $names = ['Kasbon', 'Pinjaman & kasbon'];

    public static function fields(): array
    {
        return [
            F::text('number', 'Nomor')->list()->search(),
            F::rel('employee_id', 'Karyawan', 'employee')->req()->filter()->search(),
            F::date('date', 'Tanggal')->req()->default(fn () => now()),
            F::money('amount', 'Pinjaman')->req()->total(),
            F::money('installment', 'Potong per bulan')->req(),
            F::money('paid', 'Sudah dibayar')->list()->total(),
            F::status(['draft' => 'Diajukan', 'berjalan' => 'Berjalan', 'lunas' => 'Lunas']),
            F::area('notes', 'Catatan'),
        ];
    }

    public static function locked(Model $record): bool
    {
        return $record->status !== 'draft';
    }

    public static function rowActions(): array
    {
        return [Act::make('cairkan', 'Cairkan', 'heroicon-m-banknotes', fn (EmployeeLoan $record, array $data) => HrService::disburseLoan($record, (int) $data['account_id']), 'Kasbon dicairkan. Angsurannya dipotong otomatis dari gaji.', 'success', [Pick::cash()])->visible(fn (EmployeeLoan $record) => $record->status === 'draft' && Perm::can('penggajian', 'proses'))];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageEmployeeLoan::route('/'),
        ];
    }
}
