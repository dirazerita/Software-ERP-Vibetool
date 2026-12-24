<?php

namespace App\Filament\Resources\Sdm;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Appraisal;
use Illuminate\Database\Eloquent\Model;

class AppraisalResource extends ErpResource
{
    protected static ?string $model = Appraisal::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar-square';

    public static ?string $module = 'sdm';

    public static ?string $cluster_ = 'Pengembangan';

    public static int $order = 50;

    public static array $names = ['Penilaian', 'Penilaian kinerja'];

    public static function fields(): array
    {
        return [
            F::rel('employee_id', 'Karyawan', 'employee')->req()->filter()->search(),
            F::text('period', 'Periode')->req()->default(fn () => 'Semester '.(now()->month <= 6 ? 1 : 2).' '.now()->year)->search(),
            F::rel('reviewer_id', 'Penilai', 'reviewer')->default(fn () => auth()->id()),
            F::json('items', 'Indikator (KPI)', [
                F::text('indikator', 'Indikator')->req(),
                F::num('bobot', 'Bobot')->req()->default(20)->span(100),
                F::num('target', 'Target')->span(120),
                F::num('capaian', 'Capaian')->span(120),
                F::num('nilai', 'Nilai (0-100)')->req()->default(0)->span(130),
            ]),
            F::num('score', 'Nilai akhir')->list(),
            F::select('status', 'Status', ['draft' => 'Draf', 'selesai' => 'Selesai'])->default('draft')->filter(),
            F::area('notes', 'Catatan dan rencana pengembangan'),
        ];
    }

    public static function saved(Model $record): void
    {
        $items = collect($record->items ?? []);
        $weight = $items->sum(fn ($i) => (float) ($i['bobot'] ?? 0));
        $record->update(['score' => $weight > 0 ? round($items->sum(fn ($i) => (float) $i['bobot'] * (float) $i['nilai']) / $weight, 2) : 0]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageAppraisal::route('/'),
        ];
    }
}
