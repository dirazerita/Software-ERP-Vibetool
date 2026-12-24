<?php

namespace App\Filament\Resources\Lingkungan;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\RiskItem;
use App\Services\SafetyService;

class RiskItemResource extends ErpResource
{
    protected static ?string $model = RiskItem::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-table-cells';

    public static ?string $module = 'lingkungan';

    public static ?string $cluster_ = 'Keselamatan kerja';

    public static int $order = 32;

    public static array $names = ['Penilaian risiko', 'Penilaian risiko'];

    public static bool $importable = true;

    public static function fields(): array
    {
        return [
            F::text('activity', 'Kegiatan')->req()->search(),
            F::text('hazard', 'Bahaya')->req()->search(),
            F::text('effect', 'Akibat'),
            F::select('likelihood', 'Kemungkinan', SafetyService::LIKELY)->req()->default(3)->form(),
            F::select('severity', 'Keparahan', SafetyService::SEVERE)->req()->default(3)->form(),
            F::num('score', 'Risiko awal')->list()->column(fn ($c) => $c->badge()->color(fn ($state) => SafetyService::color((int) $state))),
            F::area('controls', 'Pengendalian')->req(),
            F::select('likelihood_after', 'Kemungkinan setelah dikendalikan', SafetyService::LIKELY)->req()->default(2)->form(),
            F::select('severity_after', 'Keparahan setelah dikendalikan', SafetyService::SEVERE)->req()->default(2)->form(),
            F::num('score_after', 'Sisa risiko')->list()->column(fn ($c) => $c->badge()->color(fn ($state) => SafetyService::color((int) $state))),
            F::rel('employee_id', 'Penanggung jawab', 'employee'),
            F::date('review_at', 'Tinjau lagi'),
        ];
    }

    public static function saving(array $data): array
    {
        return SafetyService::score($data);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRiskItem::route('/'),
            'create' => Pages\CreateRiskItem::route('/baru'),
            'view' => Pages\ViewRiskItem::route('/{record}'),
            'edit' => Pages\EditRiskItem::route('/{record}/ubah'),
        ];
    }
}
