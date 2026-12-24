<?php

namespace App\Filament\Resources\Proyek;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Task;
use App\Models\Timesheet;
use App\Support\Perm;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Model;

class TimesheetResource extends ErpResource
{
    protected static ?string $model = Timesheet::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clock';

    public static ?string $module = 'proyek';

    public static ?string $cluster_ = 'Proyek';

    public static int $order = 30;

    public static array $names = ['Jam kerja', 'Timesheet'];

    public static function fields(): array
    {
        return [
            F::rel('employee_id', 'Karyawan', 'employee')->req()->filter()->search(),
            F::rel('project_id', 'Proyek', 'project')->req()->filter()->tune(fn ($c) => $c->live()),
            F::select('task_id', 'Tugas', [])->form()->opts(fn (Get $get) => Task::where('project_id', $get('project_id'))->pluck('title', 'id')->all()),
            F::date('date', 'Tanggal')->req()->default(fn () => now())->filter(),
            F::num('hours', 'Jam')->req()->total()->tune(fn ($c) => $c->minValue(0.25)->maxValue(24)),
            F::text('description', 'Pekerjaan')->search(),
            F::bool('billable', 'Bisa ditagih')->default(true),
            F::money('rate', 'Tarif per jam')->default(0),
            F::status(['menunggu' => 'Menunggu', 'disetujui' => 'Disetujui', 'ditagih' => 'Ditagih']),
        ];
    }

    public static function saved(Model $record): void
    {
        $e = $record->employee;
        $hourly = $e->hourly_cost ?: ($e->base_salary + $e->allowance) / 173;
        $record->update(['cost' => round($record->hours * $hourly, 2)]);
    }

    public static function locked(Model $record): bool
    {
        return $record->status !== 'menunggu';
    }

    public static function bulk(): array
    {
        return [Act::bulk('setujui', 'Setujui', 'heroicon-m-check', fn ($records) => $records->where('status', 'menunggu')->each->update(['status' => 'disetujui']) ? 'Jam kerja disetujui.' : null)->visible(fn () => Perm::can('proyek', 'setujui'))];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageTimesheet::route('/'),
        ];
    }
}
