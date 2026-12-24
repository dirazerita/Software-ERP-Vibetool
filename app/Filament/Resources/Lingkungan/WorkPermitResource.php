<?php

namespace App\Filament\Resources\Lingkungan;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\WorkPermit;
use App\Services\SafetyService;
use App\Support\Perm;
use Filament\Forms\Components\TextInput;
use Illuminate\Database\Eloquent\Model;

class WorkPermitResource extends ErpResource
{
    protected static ?string $model = WorkPermit::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    public static ?string $module = 'lingkungan';

    public static ?string $cluster_ = 'Keselamatan kerja';

    public static int $order = 31;

    public static array $names = ['Izin kerja', 'Izin kerja'];

    public static function fields(): array
    {
        return [
            F::text('number', 'Nomor')->search()->list(),
            F::select('kind', 'Jenis pekerjaan', SafetyService::PERMITS)->req()->filter(),
            F::text('work', 'Pekerjaan')->req()->search(),
            F::text('place', 'Tempat')->req(),
            F::datetime('starts_at', 'Mulai')->req()->default(fn () => now()),
            F::datetime('ends_at', 'Berlaku sampai')->req()->default(fn () => now()->addHours(8)),
            F::rel('employee_id', 'Pengawas', 'employee')->req(),
            F::area('workers', 'Nama pekerja'),
            F::area('hazards', 'Bahaya yang mungkin terjadi')->req(),
            F::json('controls', 'Pengaman yang wajib ada', [F::text('nama', 'Pengaman')->req(), F::bool('siap', 'Sudah siap')])->help('Kosongkan untuk memakai daftar umum menurut jenis pekerjaannya.'),
            F::rel('approved_by', 'Disetujui oleh', 'approver')->list(),
            F::status(['menunggu' => 'Menunggu', 'disetujui' => 'Berlaku', 'selesai' => 'Selesai', 'ditolak' => 'Ditolak']),
            F::area('notes', 'Catatan'),
        ];
    }

    public static function creating(array $data): array
    {
        return SafetyService::permit($data);
    }

    public static function locked(Model $record): bool
    {
        return $record->status !== 'menunggu';
    }

    public static function viewActions(): array
    {
        $wait = fn (WorkPermit $record) => $record->status === 'menunggu' && Perm::can('lingkungan', 'setujui');

        return [
            Act::make('setujui', 'Setujui', 'heroicon-m-check', fn (WorkPermit $record) => SafetyService::approve($record), 'Izin kerja berlaku.', 'success')->visible($wait),
            Act::make('tolak', 'Tolak', 'heroicon-m-x-mark', fn (WorkPermit $record, array $data) => $record->update(['status' => 'ditolak', 'notes' => $data['alasan']]), 'Izin kerja ditolak.', 'danger', [TextInput::make('alasan')->label('Alasan')->required()->maxLength(300)])->visible($wait),
            Act::make('selesai', 'Pekerjaan selesai', 'heroicon-m-flag', fn (WorkPermit $record) => $record->update(['status' => 'selesai', 'closed_at' => now()]), 'Izin kerja ditutup.', 'primary')->visible(fn (WorkPermit $record) => $record->status === 'disetujui' && Perm::can('lingkungan', 'ubah')),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListWorkPermit::route('/'),
            'create' => Pages\CreateWorkPermit::route('/baru'),
            'view' => Pages\ViewWorkPermit::route('/{record}'),
            'edit' => Pages\EditWorkPermit::route('/{record}/ubah'),
        ];
    }
}
