<?php

namespace App\Filament\Pages\Proyek;

use App\Erp\ErpPage;
use App\Models\Project;
use App\Models\Task;
use App\Services\ProjectService;
use Carbon\Carbon;
use Livewire\Attributes\Url;

class JadwalGantt extends ErpPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-bars-3-center-left';

    protected static ?string $slug = 'jadwal-gantt';

    public static ?string $module = 'proyek';

    public static ?string $cluster_ = 'Proyek';

    public static int $order = 22;

    public static string $label = 'Jadwal (Gantt)';

    protected string $view = 'erp.gantt';

    #[Url]
    public ?string $proyek = null;

    public function mount(): void
    {
        $this->proyek ??= (string) Project::where('status', 'berjalan')->value('id');
    }

    protected function getViewData(): array
    {
        $p = Project::find((int) $this->proyek);
        $tasks = $p ? Task::with('employee')->where('project_id', $p->id)->where('status', '!=', 'batal')->whereNotNull('due_date')->orderBy('starts_at')->orderBy('due_date')->get() : collect();
        $from = $tasks->min(fn ($t) => $t->starts_at ?? $t->due_date);
        $to = $tasks->max('due_date');

        return ['proyeks' => Project::where('status', '!=', 'batal')->orderBy('name')->pluck('name', 'id'), 'p' => $p, 'tugas' => $tasks, 'dari' => $from ? Carbon::parse($from)->startOfWeek() : now(), 'sampai' => $to ? Carbon::parse($to)->endOfWeek() : now()->addWeek(), 'kurva' => $p ? ProjectService::sCurve($p) : []];
    }
}
