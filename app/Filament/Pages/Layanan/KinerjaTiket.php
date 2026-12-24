<?php

namespace App\Filament\Pages\Layanan;

use App\Erp\ReportPage;
use App\Models\Ticket;

class KinerjaTiket extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?string $slug = 'kinerja-tiket';

    public static ?string $module = 'layanan';

    public static ?string $cluster_ = 'Laporan';

    public static int $order = 70;

    public static string $label = 'Kinerja layanan';

    public function tables(): array
    {
        $rows = Ticket::with('employee')->whereBetween('created_at', [$this->dari.' 00:00:00', $this->sampai.' 23:59:59'])->get();
        $out = $rows->groupBy(fn ($t) => $t->employee?->name ?? 'Belum ditugaskan')->map(function ($g, $name) {
            $done = $g->whereNotNull('resolved_at');
            $ok = $done->filter(fn ($t) => ! $t->sla_due_at || $t->resolved_at <= $t->sla_due_at)->count();

            return static::row([$name, $g->count(), $done->count(), $done->count() ? round($ok / $done->count() * 100, 1).'%' : '', $done->count() ? round($done->avg(fn ($t) => $t->created_at->diffInMinutes($t->resolved_at)) / 60, 1) : '', ($r = $g->whereNotNull('rating')->avg('rating')) ? round($r, 1) : '']);
        })->values()->all();

        return [['judul' => 'Tiket per petugas', 'kolom' => ['Petugas', 'Masuk', 'Selesai', 'Sesuai SLA', 'Rata-rata jam selesai', 'Nilai pelanggan'], 'kanan' => [false, true, true, true, true, true], 'baris' => $out]];
    }
}
