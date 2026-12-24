<?php

namespace App\Filament\Pages\Pos;

use App\Erp\Act;
use App\Erp\ErpPage;
use App\Exceptions\BizException;
use App\Models\DiningOrder;
use App\Models\DiningTable;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\TableBooking;
use App\Services\PosService;
use App\Services\RestaurantService;
use App\Support\Perm;
use Filament\Notifications\Notification;

class Restoran extends ErpPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-storefront';

    protected static ?string $slug = 'restoran';

    public static ?string $module = 'pos';

    public static ?string $cluster_ = 'Restoran';

    public static int $order = 41;

    public static string $label = 'Layar restoran';

    protected static string $need = 'buat';

    protected string $view = 'erp.restoran';

    #[Url]
    public ?int $pesanan = null;

    public string $kata = '';

    public ?string $kategori = null;

    /** Menu yang sedang dipilih isiannya. */
    public ?int $menuId = null;

    public $jumlah = 1;

    public string $catatan = '';

    public array $pilih = [];

    /** Pembayaran. */
    public bool $kasir = false;

    public array $bagian = [];

    public string $cara = 'tunai';

    public $uang = null;

    public ?array $struk = null;

    public ?string $pindah = null;

    protected function order(): DiningOrder
    {
        Perm::authorize('pos', 'buat');

        return DiningOrder::findOrFail((int) $this->pesanan);
    }

    public function bukaMeja(int $id): void
    {
        Perm::authorize('pos', 'buat');
        $table = DiningTable::findOrFail($id);
        Act::try(fn () => $this->pesanan = RestaurantService::open($table)->id);
        RestaurantService::answered($table);
    }

    public function bukaLain(string $jenis): void
    {
        Perm::authorize('pos', 'buat');
        abort_unless(in_array($jenis, ['bungkus', 'antar'], true), 404);
        Act::try(fn () => $this->pesanan = RestaurantService::open(null, $jenis)->id);
    }

    public function tutup(): void
    {
        $o = $this->pesanan ? DiningOrder::find($this->pesanan) : null;
        // Meja yang dibuka tanpa isi langsung kosong lagi.
        if ($o && $o->status === 'buka' && ! $o->items()->exists()) {
            $o->delete();
        }
        $this->reset('pesanan', 'menuId', 'kasir', 'bagian', 'kata', 'kategori');
    }

    public function pilihMenu(int $id): void
    {
        $this->reset('jumlah', 'catatan', 'pilih');
        if (RestaurantService::groups(Product::findOrFail($id))->isEmpty()) {
            Act::try(fn () => RestaurantService::add($this->order(), $id, 1));

            return;
        }
        $this->menuId = $id;
    }

    public function tambah(): void
    {
        $picked = array_map(fn ($v) => is_array($v) ? array_keys(array_filter($v)) : array_filter([$v]), $this->pilih);
        Act::try(fn () => RestaurantService::add($this->order(), (int) $this->menuId, (float) $this->jumlah, $picked, $this->catatan)) && $this->menuId = null;
    }

    public function ubahJumlah(int $id, int $arah): void
    {
        $this->order();
        $i = RestaurantService::item($id);
        abort_unless((int) $i->dining_order_id === (int) $this->pesanan && $i->status === 'draf', 403);
        $i->qty + $arah > 0 ? $i->update(['qty' => $i->qty + $arah]) : $i->delete();
    }

    public function catat(int $id, string $isi): void
    {
        $this->order();
        $i = RestaurantService::item($id);
        abort_unless((int) $i->dining_order_id === (int) $this->pesanan && $i->status === 'draf', 403);
        $i->update(['note' => mb_substr(trim($isi), 0, 200) ?: null]);
    }

    public function hapus(int $id): void
    {
        $this->order();
        $i = RestaurantService::item($id);
        abort_unless((int) $i->dining_order_id === (int) $this->pesanan, 403);
        Act::try(fn () => RestaurantService::void($i));
    }

    public function kirim(): void
    {
        Act::try(fn () => RestaurantService::send($this->order())) && Notification::make()->title('Pesanan dikirim ke dapur.')->success()->send();
    }

    public function pindahkan(): void
    {
        $to = DiningTable::find((int) $this->pindah);
        if ($to && Act::try(fn () => RestaurantService::move($this->order(), $to))) {
            $this->pesanan = DiningOrder::where('dining_table_id', $to->id)->where('status', 'buka')->value('id');
            $this->pindah = null;
            Notification::make()->title('Pesanan pindah ke meja '.$to->code.'.')->success()->send();
        }
    }

    public function batal(): void
    {
        Act::try(fn () => RestaurantService::cancel($this->order())) && $this->reset('pesanan');
    }

    public function bukaKasir(): void
    {
        $this->order();
        $this->bagian = [];
        $this->uang = null;
        $this->kasir = true;
    }

    protected function sebagian(): ?array
    {
        $part = array_filter($this->bagian, fn ($v) => (float) $v > 0);

        return $part ?: null;
    }

    public function bayar(): void
    {
        $order = $this->order();
        if (! $session = PosService::current()) {
            Notification::make()->title('Buka shift dulu di layar kasir.')->danger()->send();

            return;
        }
        Act::try(function () use ($order, $session) {
            $total = RestaurantService::bill($order, $this->sebagian())['total'];
            $this->struk = RestaurantService::pay($order, $session, [['cara' => $this->cara, 'jumlah' => $this->cara === 'tunai' && $this->uang !== null && $this->uang !== '' ? (float) $this->uang : $total]], $this->sebagian());
        }) && $this->kasir = false;
    }

    public function selesai(): void
    {
        $this->struk = null;
        $this->bagian = [];
        DiningOrder::whereKey((int) $this->pesanan)->where('status', 'buka')->exists() || $this->reset('pesanan');
    }

    protected function getViewData(): array
    {
        $order = $this->pesanan ? DiningOrder::with('diningTable')->where('status', 'buka')->find($this->pesanan) : null;
        if (! $order) {
            $running = DiningOrder::with('items')->where('status', 'buka')->get();

            return [
                'pesan' => null, 'shift' => PosService::current(), 'jalan' => $running->keyBy('dining_table_id'), 'lain' => $running->whereNull('dining_table_id'),
                'meja' => DiningTable::where('is_active', true)->orderBy('area')->orderBy('code')->get()->groupBy(fn ($t) => $t->area ?: 'Meja'),
                'booking' => TableBooking::where('date', now()->format('Y-m-d'))->where('status', 'dipesan')->orderBy('time')->get()->groupBy('dining_table_id'),
            ];
        }
        $items = $order->items()->where('status', '!=', 'batal')->orderBy('id')->get();
        $bill = ['subtotal' => 0, 'potongan' => 0, 'pajak' => 0, 'total' => 0];
        if ($items->contains(fn ($i) => $i->qty_paid < $i->qty)) {
            try {
                $bill = RestaurantService::bill($order, $this->kasir ? $this->sebagian() : null);
            } catch (BizException $e) {
                Notification::make()->title($e->getMessage())->danger()->send();
            }
        }

        return [
            'pesan' => $order, 'isi' => $items, 'tagihan' => $bill, 'kategoris' => ProductCategory::whereIn('id', Product::where('is_sold', true)->select('category_id'))->orderBy('name')->pluck('name', 'id'),
            'barang' => Product::where('is_active', true)->where('is_sold', true)->whereDoesntHave('children')->when($this->kata !== '', fn ($q) => $q->whereLike('name', '%'.$this->kata.'%'))->when((int) $this->kategori, fn ($q, $k) => $q->where('category_id', $k))->orderBy('name')->limit(80)->get(),
            'dipilih' => $this->menuId ? Product::find($this->menuId) : null, 'mejas' => DiningTable::where('is_active', true)->whereKeyNot($order->dining_table_id ?? 0)->orderBy('code')->pluck('code', 'id'),
        ];
    }
}
