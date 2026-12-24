<?php

namespace App\Filament\Pages\Pos;

use App\Erp\Act;
use App\Erp\ErpPage;
use App\Models\Partner;
use App\Models\PosRegister;
use App\Models\PosSession;
use App\Models\ProductCategory;
use App\Services\PosService;
use App\Support\Perm;
use App\Support\Tenant;
use Filament\Notifications\Notification;

class Kasir extends ErpPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calculator';

    protected static ?string $slug = 'kasir';

    public static ?string $module = 'pos';

    public static ?string $cluster_ = 'Kasir';

    public static int $order = 10;

    public static string $label = 'Layar kasir';

    protected static string $need = 'buat';

    protected string $view = 'erp.kasir';

    public ?int $sesi = null;

    public ?int $register = null;

    public $kasAwal = 0;

    public $kasAkhir = 0;

    public function mount(): void
    {
        $this->sesi = PosService::current()?->id;
        $this->register = PosRegister::where('is_active', true)->value('id');
    }

    public function buka(): void
    {
        Act::try(fn () => $this->sesi = PosService::open((int) $this->register, (float) $this->kasAwal)->id);
    }

    public function tutup(): void
    {
        if (Act::try(fn () => PosService::close(PosSession::findOrFail($this->sesi), (float) $this->kasAkhir))) {
            Notification::make()->title('Shift ditutup.')->success()->send();
            $this->sesi = null;
        }
    }

    /** Dipanggil layar kasir untuk mencari barang. */
    public function cari(string $kata = '', ?int $kategori = null): array
    {
        Perm::authorize('pos', 'buat');

        return PosService::search($kata, $kategori);
    }

    /** Hitung promo dan total di server supaya sama dengan struk. */
    public function hitung(array $keranjang, ?string $kode = null, ?int $pelanggan = null, int $poin = 0): ?array
    {
        Perm::authorize('pos', 'buat');
        $out = null;
        Act::try(function () use (&$out, $keranjang, $kode, $pelanggan, $poin) {
            $out = PosService::quote($keranjang, $kode, $pelanggan, $poin);
        });

        return $out;
    }

    public function bayar(array $keranjang, array $bayar, ?int $pelanggan = null, ?string $kode = null, int $poin = 0, string $catatan = ''): ?array
    {
        $out = null;
        Act::try(function () use (&$out, $keranjang, $bayar, $pelanggan, $kode, $poin, $catatan) {
            $out = PosService::checkout(PosSession::findOrFail($this->sesi), $keranjang, $bayar, $pelanggan, $kode, $poin, $catatan);
        });

        return $out;
    }

    protected function getViewData(): array
    {
        $s = $this->sesi ? PosSession::with('posRegister')->find($this->sesi) : null;

        return [
            'shift' => $s, 'ringkas' => $s ? PosService::summary($s) : null, 'mesin' => PosRegister::where('is_active', true)->pluck('name', 'id'),
            'kategori' => ProductCategory::orderBy('name')->pluck('name', 'id'), 'pelanggan' => Partner::where('is_customer', true)->orderBy('name')->limit(1000)->get(['id', 'name', 'phone', 'points']),
            'nilaiPoin' => (float) Tenant::setting('loyalty.point_value', 0),
        ];
    }
}
