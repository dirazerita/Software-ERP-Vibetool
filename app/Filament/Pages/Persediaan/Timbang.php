<?php

namespace App\Filament\Pages\Persediaan;

use App\Erp\Act;
use App\Erp\ErpPage;
use App\Exceptions\BizException;
use App\Models\Document;
use App\Models\IotDevice;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Weighing;
use App\Services\IotService;
use App\Services\WeighService;
use App\Support\Perm;
use App\Support\Rp;
use Filament\Notifications\Notification;

class Timbang extends ErpPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-scale';

    protected static ?string $slug = 'timbang';

    public static ?string $module = 'persediaan';

    public static ?string $cluster_ = 'RFID dan timbangan';

    public static int $order = 51;

    public static string $label = 'Timbang';

    protected static string $need = 'buat';

    protected string $view = 'erp.timbang';

    #[Url]
    public string $cara = 'barang';

    #[Url]
    public ?string $alat = null;

    public string $berat = '';

    public string $tara = '';

    public array $isi = ['produk' => '', 'mitra' => '', 'polisi' => '', 'sopir' => '', 'dokumen' => '', 'catatan' => ''];

    public function bacaAlat(): void
    {
        $d = IotDevice::where('kind', 'timbangan')->find((int) $this->alat);
        $w = $d ? WeighService::live($d) : null;
        $w ? $this->berat = (string) $w['berat'] : Notification::make()->title('Timbangan ini belum mengirim berat.')->warning()->send();
    }

    /** Baris mentah dari timbangan yang dicolok ke komputer ini. */
    public function bacaBaris(string $baris): ?array
    {
        return IotService::weight(mb_substr($baris, 0, 200));
    }

    protected function attrs(): array
    {
        $doc = trim($this->isi['dokumen']) !== '' ? (Document::where('number', trim($this->isi['dokumen']))->first() ?? throw new BizException('Nomor dokumennya tidak ditemukan.')) : null;

        return ['product_id' => Product::whereKey((int) $this->isi['produk'])->value('id'), 'partner_id' => Partner::whereKey((int) $this->isi['mitra'])->value('id') ?? $doc?->partner_id, 'document_id' => $doc?->id, 'iot_device_id' => IotDevice::whereKey((int) $this->alat)->value('id'), 'driver' => mb_substr($this->isi['sopir'], 0, 100) ?: null, 'vehicle_plate' => strtoupper(mb_substr(trim($this->isi['polisi']), 0, 20)) ?: null, 'notes' => mb_substr($this->isi['catatan'], 0, 500) ?: null];
    }

    public function simpan(): void
    {
        Perm::authorize('persediaan', 'buat');
        Act::try(function () {
            $w = $this->cara === 'kendaraan' ? WeighService::first($this->attrs(), (float) $this->berat) : WeighService::once($this->attrs(), (float) $this->berat, (float) $this->tara);
            Notification::make()->title($w->number.($w->status === 'selesai' ? ' tersimpan, neto '.Rp::n($w->net, 3).' kg.' : ' tersimpan. Timbang lagi setelah muat atau bongkar.'))->success()->send();
            $this->reset('berat', 'isi');
        });
    }

    public function kedua(int $id): void
    {
        Perm::authorize('persediaan', 'buat');
        Act::try(function () use ($id) {
            $w = WeighService::second(Weighing::findOrFail($id), (float) $this->berat);
            Notification::make()->title($w->vehicle_plate.' selesai, neto '.Rp::n($w->net, 3).' kg.')->success()->send();
            $this->reset('berat');
        });
    }

    protected function getViewData(): array
    {
        return [
            'timbangan' => IotDevice::where('kind', 'timbangan')->where('is_active', true)->orderBy('code')->pluck('name', 'id'),
            'produks' => Product::where('type', 'stok')->where('is_active', true)->orderBy('name')->limit(1000)->pluck('name', 'id'),
            'mitras' => Partner::orderBy('name')->limit(1000)->pluck('name', 'id'),
            'menunggu' => Weighing::with('partner', 'product')->where('status', 'menunggu')->orderBy('id')->get(),
            'terakhir' => Weighing::with('product')->where('status', 'selesai')->latest('id')->limit(8)->get(),
        ];
    }
}
