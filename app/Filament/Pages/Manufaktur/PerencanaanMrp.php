<?php

namespace App\Filament\Pages\Manufaktur;

use App\Erp\Act;
use App\Erp\ErpPage;
use App\Exceptions\BizException;
use App\Models\MrpSuggestion;
use App\Services\ProductionService;
use App\Support\Perm;
use Filament\Notifications\Notification;

class PerencanaanMrp extends ErpPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-light-bulb';

    protected static ?string $slug = 'perencanaan-mrp';

    public static ?string $module = 'manufaktur';

    public static ?string $cluster_ = 'Produksi';

    public static int $order = 21;

    public static string $label = 'Perencanaan (MRP)';

    protected string $view = 'erp.mrp';

    public bool $ramalan = false;

    public array $pilih = [];

    public function hitung(): void
    {
        abort_unless(Perm::can('manufaktur', 'proses'), 403);
        Act::try(function () {
            Notification::make()->title(ProductionService::mrp($this->ramalan).' usulan dibuat.')->success()->send();
        });
        $this->pilih = [];
    }

    public function terima(): void
    {
        abort_unless(Perm::can('manufaktur', 'proses'), 403);
        Act::try(function () {
            $rows = MrpSuggestion::where('status', 'usulan')->whereIn('id', $this->pilih)->get();
            if ($rows->isEmpty()) {
                throw new BizException('Centang dulu usulannya.');
            }
            $r = ProductionService::accept($rows);
            Notification::make()->title("{$r['produksi']} perintah produksi dibuat".($r['permintaan'] ? ' dan permintaan pembelian '.$r['permintaan']->number : '').'.')->success()->send();
        });
        $this->pilih = [];
    }

    public function semua(): void
    {
        $this->pilih = $this->pilih ? [] : MrpSuggestion::where('status', 'usulan')->pluck('id')->map(fn ($i) => (string) $i)->all();
    }

    protected function getViewData(): array
    {
        return ['usulan' => MrpSuggestion::with('product.unit', 'product.vendor')->where('status', 'usulan')->orderBy('order_date')->get(), 'riwayat' => MrpSuggestion::with('product')->where('status', 'dipakai')->latest('id')->limit(10)->get()];
    }
}
