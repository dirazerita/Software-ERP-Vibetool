<?php

namespace App\Filament\Resources\Sdm;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Applicant;
use App\Models\Employee;
use App\Models\Shift;
use App\Support\Perm;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;

class ApplicantResource extends ErpResource
{
    protected static ?string $model = Applicant::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    public static ?string $module = 'sdm';

    public static ?string $cluster_ = 'Rekrutmen';

    public static int $order = 41;

    public static array $names = ['Pelamar', 'Pelamar'];

    public static function fields(): array
    {
        return [
            F::text('name', 'Nama')->req()->search(),
            F::rel('job_opening_id', 'Lowongan', 'jobOpening', 'title')->req()->filter(),
            F::text('email', 'Email')->search(),
            F::text('phone', 'Telepon'),
            F::select('stage', 'Tahap', ['baru' => 'Baru', 'seleksi' => 'Seleksi berkas', 'tes' => 'Tes', 'wawancara' => 'Wawancara', 'penawaran' => 'Penawaran', 'diterima' => 'Diterima', 'ditolak' => 'Ditolak'])->default('baru')->filter(),
            F::num('rating', 'Nilai (0-100)')->default(0),
            F::datetime('interview_at', 'Jadwal wawancara'),
            F::file('resume', 'CV'),
            F::area('cover', 'Surat lamaran'),
            F::area('notes', 'Catatan penilai'),
        ];
    }

    public static function rowActions(): array
    {
        return [Act::make('terima', 'Jadikan karyawan', 'heroicon-m-user-plus', function (Applicant $record, array $data) {
            $e = Employee::create(['name' => $record->name, 'email' => $record->email, 'phone' => $record->phone, 'joined_at' => $data['masuk'], 'base_salary' => $data['gaji'], 'department_id' => $record->jobOpening?->department_id, 'shift_id' => Shift::orderBy('id')->value('id')]);
            $record->update(['stage' => 'diterima', 'employee_id' => $e->id]);

            return $e->code.' dibuat sebagai karyawan.';
        }, null, 'success', [DatePicker::make('masuk')->label('Tanggal masuk')->default(now())->required(), TextInput::make('gaji')->label('Gaji pokok')->numeric()->prefix('Rp')->required()])->visible(fn (Applicant $record) => ! $record->employee_id && $record->stage !== 'ditolak' && Perm::can('sdm', 'proses'))];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageApplicant::route('/'),
        ];
    }
}
