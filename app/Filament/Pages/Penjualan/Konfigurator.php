<?php

namespace App\Filament\Pages\Penjualan;

use App\Erp\Act;
use App\Erp\DocumentResource;
use App\Erp\ErpPage;
use App\Exceptions\BizException;
use App\Filament\Resources\Penjualan\ConfigurationResource;
use App\Models\Configurator;
use App\Models\Partner;
use App\Services\ConfiguratorService;
use App\Support\Perm;
use Filament\Notifications\Notification;

class Konfigurator extends ErpPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-adjustments-horizontal';

    protected static ?string $slug = 'konfigurator';

    public static ?string $module = 'penjualan';

    public static ?string $cluster_ = 'Konfigurator';

    public static int $order = 50;

    public static string $label = 'Rancang pesanan';

    protected string $view = 'erp.konfigurator';

    #[Url]
    public ?string $barang = null;

    #[Url]
    public ?string $pelanggan = null;

    public array $jawab = [];

    public string $jumlah = '1';

    public function mount(): void
    {
        $this->barang ??= (string) Configurator::where('is_active', true)->orderBy('name')->value('id');
        $this->updatedBarang();
    }

    public function updatedBarang(): void
    {
        $c = $this->aturan();
        $this->jawab = $c ? ConfiguratorService::defaults($c) : [];
    }

    protected function aturan(): ?Configurator
    {
        return Configurator::where('is_active', true)->find((int) $this->barang);
    }

    public function simpan(): void
    {
        Perm::authorize('penjualan', 'buat');
        $c = $this->aturan();
        $c && Act::try(function () use ($c) {
            $x = ConfiguratorService::save($c, $this->jawab, (float) $this->jumlah, Partner::whereKey((int) $this->pelanggan)->value('id'));
            Notification::make()->title('Hasil '.$x->number.' disimpan.')->success()->send();
            $this->redirect(ConfigurationResource::getUrl('view', ['record' => $x]));
        });
    }

    public function tawarkan(): void
    {
        Perm::authorize('penjualan', 'buat');
        $c = $this->aturan();
        $c && Act::try(function () use ($c) {
            $to = Partner::whereKey((int) $this->pelanggan)->value('id') ?? throw new BizException('Pilih pelanggannya dulu.');
            $doc = ConfiguratorService::quote($c, $this->jawab, (float) $this->jumlah, $to);
            Notification::make()->title('Penawaran '.$doc->number.' dibuat.')->success()->send();
            $this->redirect(DocumentResource::link($doc));
        });
    }

    protected function getViewData(): array
    {
        $c = $this->aturan();

        return ['daftar' => Configurator::where('is_active', true)->orderBy('name')->pluck('name', 'id'), 'c' => $c, 'hasil' => $c ? ConfiguratorService::evaluate($c, $this->jawab) : null, 'mitra' => Partner::where('is_customer', true)->orderBy('name')->limit(500)->pluck('name', 'id'), 'biaya' => Perm::can('manufaktur', 'lihat') || Perm::can('persediaan', 'lihat')];
    }
}
