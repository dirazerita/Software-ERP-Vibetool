<?php

namespace App\Filament\Pages\Proyek;

use App\Erp\ReportPage;
use App\Filament\Resources\Proyek\ProjectResource;
use App\Models\Project;
use App\Services\ProjectService;

class LabaProyek extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?string $slug = 'laba-proyek';

    public static ?string $module = 'proyek';

    public static ?string $cluster_ = 'Laporan';

    public static int $order = 70;

    public static string $label = 'Laba proyek';

    protected array $uses = [];

    protected string $note = 'Pendapatan dan biaya diambil dari jurnal bertanda proyek. Tenaga dihitung dari jam kerja yang disetujui.';

    public function tables(): array
    {
        $out = Project::with('partner')->where('status', '!=', 'batal')->orderByDesc('id')->get()->map(function ($p) {
            $x = ProjectService::profit($p);

            return static::row([$p->code.' '.$p->name, $p->partner?->name, round($p->progress, 1).'%', $p->contract_value, $x['pendapatan'], $x['biaya'], $x['tenaga'], $x['laba'], $x['margin'] === null ? '' : $x['margin'].'%', $x['sisa_anggaran'], $x['komitmen']], false, ProjectResource::getUrl('view', ['record' => $p]));
        })->all();

        return [['judul' => 'Laba proyek', 'kolom' => ['Proyek', 'Pelanggan', 'Progres', 'Kontrak', 'Pendapatan', 'Biaya', 'Tenaga', 'Laba', 'Margin', 'Sisa anggaran', 'PO berjalan'], 'kanan' => [false, false, true, true, true, true, true, true, true, true, true], 'baris' => $out]];
    }
}
