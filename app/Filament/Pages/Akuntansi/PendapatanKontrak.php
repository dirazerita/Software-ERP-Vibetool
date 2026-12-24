<?php

namespace App\Filament\Pages\Akuntansi;

use App\Erp\ReportPage;
use App\Filament\Resources\Akuntansi\RevenueContractResource;
use App\Models\RevenueContract;
use App\Models\RevenueRecognition;
use App\Services\RevenueService;
use Carbon\Carbon;

class PendapatanKontrak extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar-square';

    protected static ?string $slug = 'laporan-pendapatan-kontrak';

    public static ?string $module = 'akuntansi';

    public static ?string $cluster_ = 'Pendapatan kontrak';

    public static int $order = 51;

    public static string $label = 'Laporan pendapatan kontrak';

    protected array $uses = ['tanggal'];

    public function tables(): array
    {
        $all = RevenueContract::with('partner', 'obligations')->whereIn('status', ['aktif', 'selesai'])->orderBy('date')->get();
        $period = RevenueRecognition::with('revenueObligation')->whereBetween('date', [$this->dari, $this->sampai])->get()->groupBy(fn ($r) => $r->revenueObligation->revenue_contract_id);
        $rows = $all->map(fn ($c) => static::row([$c->number.' '.$c->name, $c->partner?->name, RevenueService::total($c), (float) ($period[$c->id] ?? collect())->sum('amount'), $c->recognized, $c->billed, $c->asset, $c->liability], false, RevenueContractResource::getUrl('view', ['record' => $c])))->all();
        $rows && $rows[] = static::row(['Jumlah', '', $all->sum(fn ($c) => RevenueService::total($c)), (float) $period->flatten(1)->sum('amount'), $all->sum('recognized'), $all->sum('billed'), $all->sum('asset'), $all->sum('liability')], true);
        $left = [];
        $year = Carbon::parse($this->sampai)->year;
        foreach ($all->where('status', 'aktif') as $c) {
            $rest = round(RevenueService::total($c) - $c->recognized, 2);
            $plan = [];
            foreach (RevenueService::plan($c) as $m => $v) {
                $m > substr($this->sampai, 0, 7) && $plan[min((int) substr($m, 0, 4), $year + 2)] = ($plan[min((int) substr($m, 0, 4), $year + 2)] ?? 0) + $v;
            }
            $rest > 0.01 && $left[] = static::row([$c->number.' '.$c->name, $plan[$year] ?? 0, $plan[$year + 1] ?? 0, $plan[$year + 2] ?? 0, max(0, round($rest - array_sum($plan), 2)), $rest]);
        }

        return [
            ['judul' => 'Kontrak', 'kolom' => ['Kontrak', 'Pelanggan', 'Harga', 'Diakui periode ini', 'Sudah diakui', 'Sudah ditagih', 'Aset kontrak', 'Liabilitas kontrak'], 'kanan' => [false, false, true, true, true, true, true, true], 'baris' => $rows],
            ['judul' => 'Pendapatan yang belum diakui', 'kolom' => ['Kontrak', 'Tahun '.$year, 'Tahun '.($year + 1), 'Tahun '.($year + 2).' dan sesudahnya', 'Menunggu penyerahan', 'Jumlah'], 'kanan' => [false, true, true, true, true, true], 'baris' => $left],
        ];
    }
}
