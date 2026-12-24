<?php

namespace App\Filament\Pages\Crm;

use Livewire\Attributes\Url;
use App\Erp\ErpPage;
use App\Models\Activity;
use App\Models\ServiceOrder;
use Carbon\Carbon;

class Kalender extends ErpPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calendar';

    protected static ?string $slug = 'kalender';

    public static ?string $module = 'crm';

    public static ?string $cluster_ = 'Prospek';

    public static int $order = 31;

    public static string $label = 'Kalender';

    protected string $view = 'erp.kalender';

    #[Url]
    public ?string $bulan = null;

    public function mount(): void
    {
        $this->geser(0);
    }

    public function geser(int $n): void
    {
        $base = preg_match('/^\d{4}-\d{2}$/', (string) $this->bulan) ? Carbon::parse($this->bulan.'-01') : now()->startOfMonth();
        $this->bulan = $base->addMonthsNoOverflow($n)->format('Y-m');
    }

    protected function getViewData(): array
    {
        $start = Carbon::parse($this->bulan.'-01');
        $from = $start->copy()->startOfWeek();
        $to = $start->copy()->endOfMonth()->endOfWeek();
        $events = collect();
        foreach (Activity::with('user')->whereBetween('due_at', [$from, $to])->get() as $a) {
            $events->push(['tanggal' => $a->due_at->format('Y-m-d'), 'jam' => $a->due_at->format('H:i'), 'judul' => $a->title, 'jenis' => $a->kind, 'selesai' => (bool) $a->done_at]);
        }
        foreach (ServiceOrder::whereBetween('scheduled_at', [$from, $to])->where('status', '!=', 'batal')->get() as $s) {
            $events->push(['tanggal' => $s->scheduled_at->format('Y-m-d'), 'jam' => $s->scheduled_at->format('H:i'), 'judul' => 'Servis: '.$s->title, 'jenis' => 'servis', 'selesai' => $s->status === 'selesai']);
        }

        return ['awal' => $start, 'dari' => $from, 'sampai' => $to, 'acara' => $events->sortBy('jam')->groupBy('tanggal')];
    }
}
