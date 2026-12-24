<?php

namespace App\Filament\Pages\Manufaktur;

use App\Erp\ReportPage;
use App\Models\ProductionOperation;
use App\Models\WorkCenter;

class BebanKapasitas extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?string $slug = 'beban-kapasitas';

    public static ?string $module = 'manufaktur';

    public static ?string $cluster_ = 'Laporan';

    public static int $order = 71;

    public static string $label = 'Beban kapasitas';

    protected array $uses = [];

    protected string $note = 'Persen beban tiap pusat kerja per hari dari perintah yang direncanakan dan berjalan. Di atas 100% berarti kelebihan.';

    public function tables(): array
    {
        $days = collect(range(0, 13))->map(fn ($i) => now()->addDays($i));
        $load = ProductionOperation::whereHas('productionOrder', fn ($q) => $q->whereIn('status', ['direncanakan', 'berjalan']))->whereBetween('scheduled_date', [now()->format('Y-m-d'), now()->addDays(13)->format('Y-m-d')])->get()
            ->groupBy(fn ($o) => $o->work_center_id.'|'.$o->scheduled_date->format('Y-m-d'))->map(fn ($g) => $g->sum('planned_minutes'));
        $out = WorkCenter::orderBy('code')->get()->map(fn ($w) => static::row([$w->name, ...$days->map(fn ($d) => ($m = $load[$w->id.'|'.$d->format('Y-m-d')] ?? 0) ? round($m / max(1, $w->hours_per_day * 60) * 100).'%' : '')->all()]))->all();

        return [['judul' => '14 hari ke depan', 'kolom' => ['Pusat kerja', ...$days->map(fn ($d) => $d->format('d/m'))->all()], 'kanan' => [false, ...array_fill(0, 14, true)], 'baris' => $out]];
    }
}
