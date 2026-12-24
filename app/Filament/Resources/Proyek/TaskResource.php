<?php

namespace App\Filament\Resources\Proyek;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Task;
use App\Services\ProjectService;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Model;

class TaskResource extends ErpResource
{
    protected static ?string $model = Task::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-check-circle';

    public static ?string $module = 'proyek';

    public static ?string $cluster_ = 'Proyek';

    public static int $order = 20;

    public static array $names = ['Tugas', 'Daftar tugas'];

    public static bool $importable = true;

    public static function fields(): array
    {
        return [
            F::text('title', 'Tugas')->req()->search(),
            F::rel('project_id', 'Proyek', 'project')->filter()->tune(fn ($c) => $c->live()),
            F::rel('employee_id', 'Pelaksana', 'employee')->filter(),
            F::select('status', 'Status', ['rencana' => 'Rencana', 'dikerjakan' => 'Dikerjakan', 'tertunda' => 'Tertunda', 'selesai' => 'Selesai', 'batal' => 'Batal'])->default('rencana')->filter(),
            F::select('priority', 'Prioritas', ['rendah' => 'Rendah', 'sedang' => 'Sedang', 'tinggi' => 'Tinggi', 'mendesak' => 'Mendesak'])->default('sedang')->filter(),
            F::date('starts_at', 'Mulai'),
            F::date('due_date', 'Tenggat')->filter()->column(fn ($c) => $c->color(fn (Task $record) => $record->due_date && $record->due_date < now()->startOfDay() && ! $record->done_at ? 'danger' : null)),
            F::pct('progress', 'Progres')->default(0)->tune(fn ($c) => $c->minValue(0)->maxValue(100)),
            F::num('weight', 'Bobot')->default(1)->form(),
            F::num('estimate_hours', 'Perkiraan jam')->default(0)->form(),
            F::select('parent_id', 'Bagian dari', [])->form()->opts(fn (Get $get, ?Task $record) => Task::where('project_id', $get('project_id'))->when($record, fn ($q) => $q->whereKeyNot($record->id))->pluck('title', 'id')->all()),
            F::select('depends_on', 'Menunggu tugas', [])->form()->opts(fn (Get $get, ?Task $record) => Task::where('project_id', $get('project_id'))->when($record, fn ($q) => $q->whereKeyNot($record->id))->pluck('title', 'id')->all()),
            F::area('description', 'Keterangan'),
        ];
    }

    public static function saved(Model $record): void
    {
        ProjectService::taskSaved($record);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageTask::route('/'),
        ];
    }
}
