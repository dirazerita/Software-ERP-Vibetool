<?php

namespace App\Filament\Resources\Sdm;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Employee;
use App\Models\Shift;

class EmployeeResource extends ErpResource
{
    protected static ?string $model = Employee::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-identification';

    public static ?string $module = 'sdm';

    public static ?string $cluster_ = 'Karyawan';

    public static int $order = 10;

    public static array $names = ['Karyawan', 'Karyawan'];

    public static bool $importable = true;

    public static function fields(): array
    {
        return [
            F::text('code', 'Kode')->search()->help('Kosongkan untuk nomor otomatis.'),
            F::text('name', 'Nama')->req()->search(),
            F::image('photo', 'Foto')->form(),
            F::rel('branch_id', 'Cabang', 'branch')->filter()->more(),
            F::rel('department_id', 'Departemen', 'department')->filter(),
            F::rel('position_id', 'Jabatan', 'position'),
            F::rel('manager_id', 'Atasan', 'manager')->form(),
            F::rel('shift_id', 'Shift', 'shift')->form()->default(fn () => Shift::orderBy('id')->value('id')),
            F::rel('user_id', 'Akun login', 'user')->form()->help('Agar karyawan bisa absen dan mengajukan cuti sendiri.'),
            F::text('device_pin', 'Nomor di mesin absensi')->form()->help('Kosongkan bila sama dengan kode karyawan.'),
            F::bool('is_sales', 'Tim sales')->form(),
            F::date('joined_at', 'Tanggal masuk')->req()->default(fn () => now()),
            F::select('contract_type', 'Status kerja', ['tetap' => 'Tetap', 'kontrak' => 'Kontrak', 'magang' => 'Magang', 'harian' => 'Harian'])->default('tetap')->filter(),
            F::date('contract_ends_at', 'Kontrak berakhir')->more()->column(fn ($c) => $c->color(fn (Employee $record) => $record->contract_ends_at && $record->contract_ends_at < now()->addDays(30) ? 'danger' : null)),
            F::select('status', 'Status', ['aktif' => 'Aktif', 'keluar' => 'Keluar'])->default('aktif')->filter(),
            F::date('resigned_at', 'Tanggal keluar')->form(),
            F::select('gender', 'Jenis kelamin', ['L' => 'Laki-laki', 'P' => 'Perempuan'])->form()->section('Data pribadi'),
            F::date('birth_date', 'Tanggal lahir')->form()->section('Data pribadi'),
            F::text('phone', 'Telepon')->section('Data pribadi')->search(),
            F::text('email', 'Email')->form()->section('Data pribadi')->tune(fn ($c) => $c->email()),
            F::text('nik', 'NIK')->form()->section('Data pribadi'),
            F::text('npwp', 'NPWP')->form()->section('Data pribadi'),
            F::area('address', 'Alamat')->section('Data pribadi'),
            F::num('leave_quota', 'Jatah cuti setahun')->default(12)->form()->section('Data pribadi'),
        ];
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'code', 'phone'];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEmployee::route('/'),
            'create' => Pages\CreateEmployee::route('/baru'),
            'view' => Pages\ViewEmployee::route('/{record}'),
            'edit' => Pages\EditEmployee::route('/{record}/ubah'),
        ];
    }
}
