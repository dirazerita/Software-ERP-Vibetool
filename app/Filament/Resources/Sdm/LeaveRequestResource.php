<?php

namespace App\Filament\Resources\Sdm;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\LeaveRequest;
use App\Services\ApprovalService;
use App\Services\HrService;
use App\Support\Perm;
use Filament\Forms\Components\TextInput;
use Illuminate\Database\Eloquent\Model;

class LeaveRequestResource extends ErpResource
{
    protected static ?string $model = LeaveRequest::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-paper-airplane';

    public static ?string $module = 'sdm';

    public static ?string $cluster_ = 'Waktu kerja';

    public static int $order = 23;

    public static array $names = ['Cuti & izin', 'Cuti & izin'];

    public static function fields(): array
    {
        return [
            F::rel('employee_id', 'Karyawan', 'employee')->req()->filter()->search(),
            F::rel('leave_type_id', 'Jenis', 'leaveType')->req()->filter(),
            F::date('starts_at', 'Mulai')->req()->filter(),
            F::date('ends_at', 'Sampai')->req(),
            F::num('days', 'Hari')->list(),
            F::area('reason', 'Alasan'),
            F::status(['menunggu' => 'Menunggu', 'disetujui' => 'Disetujui', 'ditolak' => 'Ditolak', 'batal' => 'Batal']),
        ];
    }

    public static function store(array $data): Model
    {
        return HrService::requestLeave($data);
    }

    public static function locked(Model $record): bool
    {
        return true;
    }

    public static function rowActions(): array
    {
        $open = fn (LeaveRequest $record) => $record->status === 'menunggu' && ! ApprovalService::pending($record) && Perm::can('sdm', 'setujui');

        return [
            Act::make('setuju', 'Setujui', 'heroicon-m-check', fn (LeaveRequest $record) => HrService::approveLeave($record), 'Cuti disetujui.', 'success', [], true)->visible($open),
            Act::make('tolak', 'Tolak', 'heroicon-m-x-mark', fn (LeaveRequest $record, array $data) => $record->update(['status' => 'ditolak', 'note' => $data['note'], 'approved_by' => auth()->id()]) ? 'Pengajuan ditolak.' : null, null, 'danger', [TextInput::make('note')->label('Alasan')->required()])->visible($open),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageLeaveRequest::route('/'),
        ];
    }
}
