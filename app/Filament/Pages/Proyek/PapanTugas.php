<?php

namespace App\Filament\Pages\Proyek;

use Livewire\Attributes\Url;
use App\Erp\ErpPage;
use App\Models\Project;
use App\Models\Task;
use App\Services\ProjectService;
use App\Support\Perm;

class PapanTugas extends ErpPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-view-columns';

    protected static ?string $slug = 'papan-tugas';

    public static ?string $module = 'proyek';

    public static ?string $cluster_ = 'Proyek';

    public static int $order = 21;

    public static string $label = 'Papan tugas';

    protected string $view = 'erp.papan';

    #[Url]
    public ?string $proyek = null;

    public function move(int $id, string $column): void
    {
        abort_unless(Perm::can('proyek', 'ubah'), 403);
        abort_unless(in_array($column, ['rencana', 'dikerjakan', 'tertunda', 'selesai'], true), 422);
        $task = Task::findOrFail($id);
        $task->update(['status' => $column]);
        ProjectService::taskSaved($task);
    }

    protected function getViewData(): array
    {
        $tasks = Task::with('project', 'employee')->when((int) $this->proyek, fn ($q, $id) => $q->where('project_id', $id))->where(fn ($q) => $q->whereNull('done_at')->orWhere('done_at', '>=', now()->subDays(30)))->orderBy('due_date')->limit(500)->get()->groupBy('status');

        return ['proyeks' => Project::where('status', '!=', 'batal')->orderBy('name')->pluck('name', 'id'), 'kolom' => collect(['rencana' => ['Rencana', 'gray'], 'dikerjakan' => ['Dikerjakan', 'info'], 'tertunda' => ['Tertunda', 'warning'], 'selesai' => ['Selesai', 'success']])->map(fn ($c, $key) => [
            'id' => $key, 'nama' => $c[0], 'warna' => $c[1], 'info' => ($tasks[$key] ?? collect())->count().' tugas',
            'kartu' => ($tasks[$key] ?? collect())->map(fn ($t) => ['id' => $t->id, 'judul' => $t->title, 'sub' => $t->project?->name, 'kiri' => $t->employee?->name ?? 'Belum ada pelaksana', 'kanan' => $t->due_date?->format('d/m'), 'telat' => $t->due_date && $t->due_date < now()->startOfDay() && ! $t->done_at, 'url' => null])->all(),
        ])->values()->all()];
    }
}
