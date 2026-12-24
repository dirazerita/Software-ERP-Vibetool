<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\DiningItem;
use App\Models\DiningOrder;
use App\Models\DiningTable;
use App\Models\KitchenStation;
use App\Models\ModifierGroup;
use App\Models\PosSession;
use App\Models\Product;
use App\Models\TableBooking;
use App\Support\Once;
use App\Support\Perm;
use App\Support\Rp;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Restoran: meja, pesanan ke dapur, pesan lewat QR, dan pembayaran per meja. */
class RestaurantService
{
    public const KINDS = ['meja' => 'Makan di tempat', 'bungkus' => 'Bungkus', 'antar' => 'Antar'];

    public const STEPS = ['draf' => 'Belum dikirim', 'menunggu' => 'Menunggu kasir', 'antre' => 'Antre', 'dimasak' => 'Dimasak', 'siap' => 'Siap', 'diantar' => 'Sudah diantar', 'batal' => 'Batal'];

    protected const NEXT = ['antre' => ['dimasak', 'started_at'], 'dimasak' => ['siap', 'ready_at'], 'siap' => ['diantar', 'served_at']];

    /** Pilihan yang berlaku untuk satu menu. */
    public static function groups(Product $p): Collection
    {
        return ModifierGroup::where('is_active', true)->orderBy('id')->get()->filter(fn ($g) => in_array($p->id, array_map('intval', $g->product_ids ?? []), true) || ($p->category_id && in_array($p->category_id, array_map('intval', $g->category_ids ?? []), true)))->values();
    }

    /**
     * Harga tambahan dan tulisan dari pilihan tamu. Harganya selalu dari server.
     * $picked: [id kelompok => [nama pilihan, ...]]
     *
     * @return array{0: float, 1: string}
     */
    public static function choices(Product $p, array $picked): array
    {
        if (! $picked) {
            return [0.0, ''];
        }
        $more = 0.0;
        $text = [];
        foreach (static::groups($p) as $g) {
            $names = array_values(array_unique(array_filter((array) ($picked[$g->id] ?? []))));
            if (count($names) > max(1, $g->max_pick)) {
                throw new BizException("Pilihan {$g->name} paling banyak {$g->max_pick}.");
            }
            foreach ($names as $name) {
                $option = collect($g->options ?? [])->firstWhere('nama', $name) ?? throw new BizException("Pilihan $name tidak tersedia.");
                $more += (float) ($option['harga'] ?? 0);
                $text[] = $name;
            }
        }

        return [$more, implode(', ', $text)];
    }

    protected static function assertChosen(Product $p, array $picked): void
    {
        foreach (static::groups($p) as $g) {
            if (count(array_filter((array) ($picked[$g->id] ?? []))) < $g->min_pick) {
                throw new BizException("Pilih dulu {$g->name} untuk {$p->name}.");
            }
        }
    }

    public static function station(Product $p): ?int
    {
        $all = KitchenStation::where('is_active', true)->orderBy('id')->get();

        return ($all->first(fn ($s) => $p->category_id && in_array($p->category_id, array_map('intval', $s->category_ids ?? []), true)) ?? $all->first(fn ($s) => empty($s->category_ids)) ?? $all->first())?->id;
    }

    /** Buka pesanan. Meja yang sudah terisi mengembalikan pesanan yang sedang berjalan. */
    public static function open(?DiningTable $table, string $kind = 'meja', array $attrs = []): DiningOrder
    {
        if ($kind === 'meja' && ! $table) {
            throw new BizException('Pilih meja dulu.');
        }
        $make = fn () => DiningOrder::create($attrs + ['dining_table_id' => $table?->id, 'pos_register_id' => $table?->pos_register_id, 'kind' => $kind, 'opened_at' => now(), 'user_id' => auth()->id()]);
        if (! $table) {
            return $make();
        }

        return Once::run($table, fn () => DiningOrder::where('dining_table_id', $table->id)->where('status', 'buka')->first() ?? $make());
    }

    public static function add(DiningOrder $order, int $productId, float $qty, array $picked = [], ?string $note = null, string $source = 'kasir', string $status = 'draf'): DiningItem
    {
        if ($order->status !== 'buka') {
            throw new BizException('Pesanan ini sudah ditutup.');
        }
        $p = Product::where('is_active', true)->where('is_sold', true)->find($productId) ?? throw new BizException('Menu tidak ditemukan.');
        if ($qty <= 0 || $qty > 999) {
            throw new BizException('Jumlahnya tidak benar.');
        }
        static::assertChosen($p, $picked);
        [$more, $text] = static::choices($p, $picked);

        return $order->items()->create([
            'product_id' => $p->id, 'kitchen_station_id' => static::station($p), 'name' => $p->name.($text !== '' ? ' ('.$text.')' : ''), 'qty' => $qty, 'choices' => $picked ?: null, 'note' => mb_substr((string) $note, 0, 200) ?: null,
            'price' => PriceService::price($p, null, $qty)['price'] + $more, 'status' => $status, 'source' => $source, 'sent_at' => $status === 'antre' ? now() : null,
        ]);
    }

    /** Kirim yang belum dikirim, termasuk pesanan QR yang menunggu diterima kasir. */
    public static function send(DiningOrder $order): int
    {
        $n = $order->items()->whereIn('status', ['draf', 'menunggu'])->update(['status' => 'antre', 'sent_at' => now()]);
        if (! $n) {
            throw new BizException('Tidak ada menu baru untuk dikirim.');
        }

        return $n;
    }

    public static function item(int $id): DiningItem
    {
        // Baris menu tidak menyimpan perusahaan, jadi diperiksa lewat pesanan induknya.
        return DiningItem::with('diningOrder')->whereHas('diningOrder')->findOrFail($id);
    }

    /** Satu langkah maju di dapur: antre, dimasak, siap, diantar. */
    public static function advance(DiningItem $item): DiningItem
    {
        [$to, $stamp] = self::NEXT[$item->status] ?? throw new BizException('Menu ini tidak bisa dilanjutkan.');
        $item->update(['status' => $to, $stamp => now()]);

        return $item;
    }

    public static function void(DiningItem $item): void
    {
        if ($item->qty_paid > 0) {
            throw new BizException('Menu ini sudah dibayar.');
        }
        if ($item->status === 'draf') {
            $item->delete();

            return;
        }
        if (! in_array($item->status, ['menunggu', 'antre'], true) && ! Perm::can('pos', 'proses')) {
            throw new BizException('Menu yang sudah dimasak hanya bisa dibatalkan kepala kasir.');
        }
        $item->update(['status' => 'batal']);
    }

    public static function move(DiningOrder $order, DiningTable $to): void
    {
        DB::transaction(function () use ($order, $to) {
            $other = DiningOrder::where('dining_table_id', $to->id)->where('status', 'buka')->whereKeyNot($order->id)->first();
            if ($other) {
                // Meja tujuan sudah terisi: kedua pesanan digabung.
                $order->items()->update(['dining_order_id' => $other->id]);
                $other->update(['guests' => $other->guests + $order->guests]);
                $order->update(['status' => 'batal', 'closed_at' => now(), 'notes' => trim($order->notes.' Digabung ke '.$other->number)]);

                return;
            }
            $order->update(['dining_table_id' => $to->id, 'kind' => 'meja']);
        });
    }

    public static function cancel(DiningOrder $order): void
    {
        if ($order->items()->where('qty_paid', '>', 0)->exists() || $order->items()->whereIn('status', ['dimasak', 'siap', 'diantar'])->exists()) {
            throw new BizException('Pesanan yang sudah dimasak atau dibayar tidak bisa dibatalkan.');
        }
        $order->items()->update(['status' => 'batal']);
        $order->update(['status' => 'batal', 'closed_at' => now()]);
    }

    protected static function fees(DiningOrder $order): array
    {
        $rate = (float) Tenant::setting('resto.service', 0);

        return $rate > 0 && $order->kind === 'meja' ? [['nama' => 'Biaya pelayanan '.Rp::n($rate, 2).'%', 'persen' => $rate]] : [];
    }

    /** @param array<int, float>|null $only id menu => jumlah yang dibayar, untuk bayar terpisah */
    protected static function cart(DiningOrder $order, ?array $only): array
    {
        $out = [];
        foreach ($order->items()->whereNotIn('status', ['batal'])->orderBy('id')->get() as $i) {
            $left = round($i->qty - $i->qty_paid, 4);
            $qty = $only === null ? $left : min($left, max(0, (float) ($only[$i->id] ?? 0)));
            $qty > 0 && $out[$i->id] = ['id' => $i->product_id, 'qty' => $qty, 'pilihan' => $i->choices ?? []];
        }

        return $out;
    }

    public static function bill(DiningOrder $order, ?array $only = null): array
    {
        return PosService::quote(array_values(static::cart($order, $only)), null, null, 0, static::fees($order));
    }

    /** Bayar seluruh meja atau sebagian menu saja. */
    public static function pay(DiningOrder $order, PosSession $session, array $payments, ?array $only = null, ?int $partnerId = null): array
    {
        return Once::run($order, function () use ($order, $session, $payments, $only, $partnerId) {
            if ($order->status !== 'buka') {
                throw new BizException('Pesanan ini sudah ditutup.');
            }
            if ($order->items()->whereIn('status', ['draf', 'menunggu'])->exists()) {
                throw new BizException('Masih ada menu yang belum dikirim ke dapur.');
            }
            $cart = static::cart($order, $only);
            if (! $cart) {
                throw new BizException('Belum ada menu yang dibayar.');
            }
            $receipt = PosService::checkout($session, array_values($cart), $payments, $partnerId, null, 0, $order->diningTable ? 'Meja '.$order->diningTable->code : self::KINDS[$order->kind], null, null, static::fees($order));
            foreach ($cart as $id => $row) {
                $order->items()->whereKey($id)->increment('qty_paid', $row['qty']);
            }
            $left = $order->items()->where('status', '!=', 'batal')->whereColumn('qty_paid', '<', 'qty')->exists();
            $order->update(['document_id' => $receipt['id']] + ($left ? [] : ['status' => 'selesai', 'closed_at' => now()]));

            return $receipt;
        });
    }

    /** Pesanan dari tamu lewat QR meja. */
    public static function guestOrder(DiningTable $table, array $rows, ?string $name): DiningOrder
    {
        static::assertServing($table);
        if (! $rows) {
            throw new BizException('Pilih menu dulu.');
        }

        return DB::transaction(function () use ($table, $rows, $name) {
            $order = static::open($table, 'meja', ['source' => 'qr', 'customer_name' => $name]);
            if ($order->items()->where('status', 'menunggu')->count() + count($rows) > 60) {
                throw new BizException('Pesanan sebelumnya masih menunggu kasir.');
            }
            $status = Tenant::setting('resto.qr_direct', false) ? 'antre' : 'menunggu';
            foreach (array_slice($rows, 0, 40) as $r) {
                static::add($order, (int) ($r['id'] ?? 0), min(50, (float) ($r['qty'] ?? 0)), (array) ($r['pilihan'] ?? []), $r['catatan'] ?? null, 'qr', $status);
            }

            return $order;
        });
    }

    public static function serving(DiningTable $table): bool
    {
        return (bool) Tenant::setting('resto.qr', false) && $table->is_active
            && PosSession::where('status', 'buka')->when($table->pos_register_id, fn ($q, $id) => $q->where('pos_register_id', $id))->exists();
    }

    protected static function assertServing(DiningTable $table): void
    {
        static::serving($table) || throw new BizException('Pemesanan dari meja sedang tutup. Panggil pelayan kami.');
    }

    /** Panggilan dari meja (pelayan atau tagihan) tampil di layar restoran selama 15 menit. */
    public static function call(DiningTable $table, string $why): void
    {
        static::assertServing($table);
        Cache::put('meja:'.$table->id, ['untuk' => $why === 'tagihan' ? 'tagihan' : 'pelayan', 'pukul' => now()->format('H:i')], now()->addMinutes(15));
    }

    public static function calls(DiningTable $table): ?array
    {
        return Cache::get('meja:'.$table->id);
    }

    public static function answered(DiningTable $table): void
    {
        Cache::forget('meja:'.$table->id);
    }

    public static function checkBooking(array $data): array
    {
        if (! empty($data['dining_table_id']) && ($data['status'] ?? 'dipesan') === 'dipesan') {
            $at = Carbon::parse(Carbon::parse($data['date'])->format('Y-m-d').' '.$data['time']);
            $clash = TableBooking::where('dining_table_id', $data['dining_table_id'])->where('date', $at->format('Y-m-d'))->where('status', 'dipesan')->when($data['id'] ?? null, fn ($q, $id) => $q->whereKeyNot($id))->get()
                ->first(fn ($b) => ($b->name !== ($data['name'] ?? null) || $b->time !== $data['time']) && abs(Carbon::parse($at->format('Y-m-d').' '.$b->time)->diffInMinutes($at)) < 120);
            if ($clash) {
                throw ValidationException::withMessages(['data.dining_table_id' => 'Meja ini sudah dipesan '.$clash->name.' jam '.mb_substr($clash->time, 0, 5).'.']);
            }
        }

        return $data;
    }

    public static function arrive(TableBooking $b): void
    {
        $table = $b->diningTable ?? throw new BizException('Pilih mejanya dulu lewat tombol ubah.');
        DB::transaction(function () use ($b, $table) {
            static::open($table, 'meja', ['customer_name' => $b->name, 'phone' => $b->phone, 'guests' => $b->guests]);
            $b->update(['status' => 'datang']);
        });
    }
}
