<?php

namespace App\Filament\Pages\Persediaan;

use App\Erp\Act;
use App\Erp\ErpPage;
use App\Filament\Resources\Persediaan\StockEntryResource;
use App\Models\IotDevice;
use App\Models\Warehouse;
use App\Services\RfidService;
use App\Services\StockService;
use App\Support\Perm;
use Filament\Notifications\Notification;

class HitungRfid extends ErpPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-signal';

    protected static ?string $slug = 'hitung-rfid';

    public static ?string $module = 'persediaan';

    public static ?string $cluster_ = 'RFID dan timbangan';

    public static int $order = 49;

    public static string $label = 'Hitung dengan RFID';

    protected string $view = 'erp.rfid';

    #[Url]
    public ?string $gudang = null;

    #[Url]
    public ?string $alat = null;

    public string $kode = '';

    public function mount(): void
    {
        $this->gudang ??= (string) StockService::defaultWarehouse();
    }

    /** Pembaca genggam yang bekerja seperti papan ketik cukup menempelkan kodenya di sini. */
    protected function epcs(): array
    {
        $d = $this->pembaca();

        return array_merge($d ? RfidService::scanned($d) : [], preg_split('/[\s,;]+/', mb_substr($this->kode, 0, 200000), -1, PREG_SPLIT_NO_EMPTY));
    }

    protected function pembaca(): ?IotDevice
    {
        return IotDevice::where('kind', 'rfid')->find((int) $this->alat);
    }

    public function ulang(): void
    {
        ($d = $this->pembaca()) && RfidService::reset($d);
        $this->kode = '';
    }

    public function opname(): void
    {
        Perm::authorize('persediaan', 'buat');
        Act::try(function () {
            $e = RfidService::opname(Warehouse::findOrFail((int) $this->gudang)->id, $this->epcs());
            $this->ulang();
            Notification::make()->title('Draf opname '.$e->number.' dibuat.')->success()->send();
            $this->redirect(StockEntryResource::getUrl('view', ['record' => $e]));
        });
    }

    protected function getViewData(): array
    {
        $epcs = $this->epcs();

        return ['gudangs' => Warehouse::orderBy('name')->pluck('name', 'id'), 'pembacas' => IotDevice::where('kind', 'rfid')->where('is_active', true)->orderBy('code')->pluck('name', 'id'), 'terbaca' => count(array_unique($epcs)), 'hasil' => $epcs && (int) $this->gudang ? RfidService::compare((int) $this->gudang, $epcs) : null];
    }
}
