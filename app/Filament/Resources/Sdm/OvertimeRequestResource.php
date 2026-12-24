<?php

namespace App\Filament\Resources\Sdm;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\OvertimeRequest;
use App\Services\ApprovalService;
use App\Services\HrService;
use App\Support\Perm;
use Illuminate\Database\Eloquent\Model;

class OvertimeRequestResource extends ErpResource
{
    protected static ?string $model = OvertimeRequest::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-moon';

    public static ?string $module = 'sdm';

    public static ?string $cluster_ = 'Waktu kerja';

    public static int $order = 25;

    public static array $names = ['Lembur', 'Lembur'];

    public static function fields(): array
    {
        return [
            F::rel('employee_id', 'Karyawan', 'employee')->req()->filter()->search(),
            F::date('date', 'Tanggal')->req()->filter()->default(fn () => now()),
            F::num('hours', 'Jam')->req()->tune(fn ($c) => $c->minValue(0.5)->maxValue(12)),
            F::bool('is_holiday', 'Hari libur'),
            F::area('reason', 'Alasan'),
            F::money('amount', 'Upah lembur')->list()->total(),
            F::status(['menunggu' => 'Menunggu', 'disetujui' => 'Disetujui', 'ditolak' => 'Ditolak']),
        ];
    }

    public static function store(array $data): Model
    {
        $row = OvertimeRequest::create($data);
        ApprovalService::request($row, 'lembur', (float) $row->hours);

        return $row;
    }

    public static function locked(Model $record): bool
    {
        return $record->status !== 'menunggu';
    }

    public static function rowActions(): array
    {
        $open = fn (OvertimeRequest $record) => $record->status === 'menunggu' && ! ApprovalService::pending($record) && Perm::can('sdm', 'setujui');

        return [
            Act::make('setuju', 'Setujui', 'heroicon-m-check', fn (OvertimeRequest $record) => HrService::approveOvertime($record), 'Lembur disetujui.', 'success', [], true)->visible($open),
            Act::make('tolak', 'Tolak', 'heroicon-m-x-mark', fn (OvertimeRequest $record) => $record->update(['status' => 'ditolak', 'approved_by' => auth()->id()]) ? 'Lembur ditolak.' : null, null, 'danger', [], true)->visible($open),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageOvertimeRequest::route('/'),
        ];
    }
}
