<?php

namespace App\Filament\Pages\Manufaktur;

use App\Erp\ErpPage;
use App\Models\IotAlert;
use App\Models\IotDevice;
use App\Models\ProductionOperation;
use App\Models\WorkCenter;

class PabrikLangsung extends ErpPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-office-2';

    protected static ?string $slug = 'pabrik-langsung';

    public static ?string $module = 'manufaktur';

    public static ?string $cluster_ = 'Alat tersambung';

    public static int $order = 40;

    public static string $label = 'Pabrik langsung';

    protected string $view = 'erp.pabrik';

    protected function getViewData(): array
    {
        $alat = IotDevice::with('workCenter', 'machine')->whereIn('kind', ['mesin', 'sensor'])->where('is_active', true)->orderBy('code')->get();
        $ops = ProductionOperation::with('productionOrder.product')->where('status', 'dikerjakan')->whereHas('productionOrder')->get()->groupBy('work_center_id');

        return [
            'pusat' => WorkCenter::where('is_active', true)->orderBy('code')->get()->map(fn ($w) => ['w' => $w, 'kerja' => $ops[$w->id] ?? collect(), 'alat' => $alat->filter(fn ($d) => ($d->work_center_id ?: $d->machine?->work_center_id) === $w->id)]),
            'lain' => $alat->filter(fn ($d) => ! ($d->work_center_id ?: $d->machine?->work_center_id)),
            'peringatan' => IotAlert::with('iotDevice')->where('status', 'baru')->latest('id')->limit(10)->get(),
        ];
    }
}
