<?php

namespace App\Filament\Resources\Penggajian;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Employee;
use App\Services\Pph21;
use Illuminate\Database\Eloquent\Model;

class SalaryResource extends ErpResource
{
    protected static ?string $model = Employee::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $slug = 'gaji-karyawan';

    public static ?string $module = 'penggajian';

    public static ?string $cluster_ = 'Pengaturan gaji';

    public static int $order = 20;

    public static array $names = ['Gaji karyawan', 'Gaji karyawan'];

    public static function fields(): array
    {
        return [
            F::text('code', 'Kode')->list()->search(),
            F::text('name', 'Nama')->ro()->search(),
            F::money('base_salary', 'Gaji pokok')->req(),
            F::money('allowance', 'Tunjangan tetap')->default(0),
            F::money('meal_per_day', 'Uang makan per hari hadir')->default(0),
            F::money('hourly_cost', 'Biaya per jam (untuk proyek)')->default(0)->form(),
            F::select('ptkp', 'Status PTKP', array_combine(array_keys(Pph21::PTKP), array_keys(Pph21::PTKP)))->default('TK/0')->filter(),
            F::bool('bpjs_health', 'BPJS Kesehatan')->default(true),
            F::bool('bpjs_jht', 'BPJS JHT, JKK, JKM')->default(true),
            F::bool('bpjs_jp', 'BPJS Pensiun')->default(true),
            F::text('bank_name', 'Bank'),
            F::text('bank_number', 'Nomor rekening')->form(),
            F::text('bank_holder', 'Atas nama')->form(),
            F::lines('components', 'Tunjangan dan potongan khusus', [
                F::rel('payroll_component_id', 'Komponen', 'payrollComponent')->req(),
                F::money('amount', 'Jumlah')->req()->span(200),
            ]),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSalary::route('/'),
            'create' => Pages\CreateSalary::route('/baru'),
            'edit' => Pages\EditSalary::route('/{record}/ubah'),
        ];
    }
}
