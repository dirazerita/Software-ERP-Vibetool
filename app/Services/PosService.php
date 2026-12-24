<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\Account;
use App\Models\Document;
use App\Models\Partner;
use App\Models\PosRegister;
use App\Models\PosSession;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Support\Once;
use App\Support\Perm;
use App\Support\Rp;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Kasir: shift, pencarian barang, hitungan promo, dan pembayaran campuran. */
class PosService
{
    public const METHODS = ['tunai' => 'Tunai', 'qris' => 'QRIS', 'kartu' => 'Kartu', 'transfer' => 'Transfer', 'ewallet' => 'E-wallet', 'tempo' => 'Bon (bayar nanti)'];

    public static function current(): ?PosSession
    {
        return PosSession::where('user_id', auth()->id())->where('status', 'buka')->latest('id')->first();
    }

    public static function open(int $registerId, float $cash): PosSession
    {
        Perm::authorize('pos', 'buat');
        $register = PosRegister::where('is_active', true)->find($registerId) ?? throw new BizException('Pilih mesin kasir dulu.');
        if (static::current()) {
            throw new BizException('Shift Anda masih terbuka.');
        }
        if ($other = PosSession::with('user')->where('pos_register_id', $register->id)->where('status', 'buka')->first()) {
            throw new BizException("{$register->name} sedang dipakai {$other->user?->name}.");
        }

        return PosSession::create(['pos_register_id' => $register->id, 'user_id' => auth()->id(), 'opened_at' => now(), 'opening_cash' => max(0, $cash), 'expected_cash' => max(0, $cash), 'status' => 'buka']);
    }

    /** Penjualan shift per cara bayar dan uang yang seharusnya ada di laci. */
    public static function summary(PosSession $s): array
    {
        $by = DB::table('payment_allocations as a')->join('payments as p', 'p.id', '=', 'a.payment_id')->join('documents as d', 'd.id', '=', 'a.document_id')
            ->where('d.pos_session_id', $s->id)->where('p.status', 'posted')->groupBy('p.method')->selectRaw('p.method, SUM(a.amount) as jumlah')->pluck('jumlah', 'method')->map(fn ($v) => (float) $v)->all();
        $docs = Document::where('pos_session_id', $s->id)->where('type', 'faktur_jual')->whereIn('status', ['terbuka', 'selesai']);
        $total = (float) (clone $docs)->sum('total');

        return ['cara' => $by, 'transaksi' => $docs->count(), 'total' => $total, 'bon' => round($total - array_sum($by), 2), 'laci' => round($s->opening_cash + ($by['tunai'] ?? 0), 2)];
    }

    public static function close(PosSession $s, float $counted): PosSession
    {
        return Once::run($s, function () use ($s, $counted) {
            Perm::authorize('pos', 'buat');
            if ($s->status !== 'buka' || ((int) $s->user_id !== (int) auth()->id() && ! Perm::can('pos', 'proses'))) {
                throw new BizException('Shift ini tidak bisa ditutup.');
            }

            return DB::transaction(function () use ($s, $counted) {
                $expected = static::summary($s)['laci'];
                $gap = round($counted - $expected, 2);
                if (abs($gap) >= 1) {
                    $cash = $s->posRegister->cash_account_id;
                    Ledger::post(['date' => now(), 'type' => 'umum', 'description' => 'Selisih kas shift '.$s->posRegister->name.' '.$s->opened_at->format('d/m/Y H:i')], [[$cash, max($gap, 0), max(-$gap, 0)], ['pembulatan', max(-$gap, 0), max($gap, 0)]], $s);
                }
                $s->update(['status' => 'tutup', 'closed_at' => now(), 'expected_cash' => $expected, 'closing_cash' => $counted]);

                return $s;
            });
        });
    }

    public static function search(string $text, ?int $category = null): array
    {
        $text = trim($text);
        $base = fn () => Product::with('unit', 'units.unit')->where('is_active', true)->where('is_sold', true)->whereDoesntHave('children');
        if ($text !== '') {
            // Kode batang persis: langsung satu barang, termasuk kode batang satuan besar.
            $unit = ProductUnit::where('barcode', $text)->whereHas('product')->first();
            $exact = $unit ? $base()->find($unit->product_id) : $base()->where(fn ($q) => $q->where('barcode', $text)->orWhere('sku', $text))->first();
            if ($exact) {
                return ['persis' => true, 'barang' => [static::item($exact, $unit)]];
            }
        }
        $rows = $base()->when($text !== '', fn ($q) => $q->where(fn ($q) => $q->whereLike('name', "%$text%")->orWhereLike('sku', "%$text%")))->when($category, fn ($q) => $q->where('category_id', $category))->orderBy('name')->limit(60)->get();

        return ['persis' => false, 'barang' => $rows->map(fn ($p) => static::item($p))->all()];
    }

    protected static function item(Product $p, ?ProductUnit $unit = null): array
    {
        $unitId = $unit->unit_id ?? $p->unit_id;

        return ['id' => $p->id, 'sku' => $p->sku, 'nama' => $p->name, 'satuan' => $unitId, 'nama_satuan' => ($unit->unit ?? $p->unit)?->name, 'harga' => $unit && $unit->price ? (float) $unit->price : $p->sale_price * ($unit->factor ?? 1),
            'stok' => $p->type === 'stok' ? (float) $p->qty_on_hand : null, 'gambar' => $p->image ? Storage::disk('public')->url($p->image) : null, 'lacak' => $p->tracking];
    }

    /** Baris keranjang dari layar hanya dipercaya untuk barang, jumlah, satuan, diskon, dan lot. Harga selalu dari server. */
    protected static function lines(array $cart, ?Partner $partner, bool $devicePrice = false): array
    {
        $out = [];
        $max = (float) Tenant::setting('pos.max_discount', 100);
        foreach (array_slice($cart, 0, 300) as $row) {
            $product = Product::where('is_active', true)->where('is_sold', true)->find((int) ($row['id'] ?? 0));
            $qty = round((float) ($row['qty'] ?? 0), 4);
            if (! $product || $qty <= 0) {
                continue;
            }
            $unitId = (int) ($row['satuan'] ?? 0) ?: $product->unit_id;
            $factor = DocumentService::factor($product, $unitId);
            $own = $factor != 1 ? $product->units()->where('unit_id', $unitId)->value('price') : null;
            $price = PriceService::price($product, $partner, $qty * $factor);
            $given = (float) ($row['disk'] ?? 0);
            if ($given < 0 || $given > $max) {
                throw new BizException("Diskon {$product->name} paling besar $max%.");
            }
            $now = $own ? (float) $own : round($price['price'] * $factor, 2);
            [$more, $text] = RestaurantService::choices($product, (array) ($row['pilihan'] ?? []));
            $now += $more;
            // Penjualan luring sudah dibayar pembeli, jadi harganya mengikuti harga di perangkat saat itu.
            $offline = $devicePrice && isset($row['harga']) && (float) $row['harga'] >= 0;
            $out[] = ['product' => $product, 'product_id' => $product->id, 'qty' => $qty, 'unit_id' => $unitId, 'factor' => $factor, 'price' => $offline ? round((float) $row['harga'], 2) : $now, 'discount' => $offline ? $given : max($given, $price['discount']), 'server' => $now, 'lot_number' => ($row['lot'] ?? '') ?: null, 'tax' => $product->tax, 'tax_id' => $product->tax_id] + ($text !== '' ? ['description' => $product->name.' ('.$text.')'] : []);
        }

        return $out;
    }

    public static function quote(array $cart, ?string $code = null, ?int $partnerId = null, int $points = 0, array $fees = []): array
    {
        $partner = $partnerId ? Partner::find($partnerId) : null;
        $lines = static::lines($cart, $partner);
        $promo = PriceService::promo(array_map(fn ($l) => ['product' => $l['product'], 'qty' => $l['qty'], 'price' => $l['price'] * (1 - $l['discount'] / 100)], $lines), 'pos', $code);
        $pointCut = static::pointValue($partner, $points);
        $sum = DocumentService::totals([...$lines, ...static::fees($fees, $lines)], ['tax_inclusive' => (bool) Tenant::setting('pos.tax_inclusive', false), 'discount_amount' => $promo['discount'] + $pointCut]);

        return [
            'baris' => array_map(fn ($l, $t) => ['id' => $l['product_id'], 'satuan' => $l['unit_id'], 'harga' => $l['price'], 'disk' => $l['discount'], 'jumlah' => $t['subtotal']], $lines, array_slice($sum['lines'], 0, count($lines))),
            'subtotal' => $sum['subtotal'], 'potongan' => $sum['discount_total'], 'pajak' => $sum['tax_total'], 'total' => round($sum['total']),
            'promo' => $promo['names'], 'gratis' => array_map(fn ($f) => ['nama' => Product::find($f['product_id'])?->name, 'qty' => $f['qty']], $promo['free']), 'poin' => $partner?->points ?? 0, 'potongan_poin' => $pointCut,
        ];
    }

    /** Biaya tambahan dari layanan lain, misalnya biaya pelayanan restoran. Tidak pernah diisi dari layar. */
    protected static function fees(array $fees, array $lines): array
    {
        $base = array_sum(array_map(fn ($l) => $l['qty'] * $l['price'] * (1 - $l['discount'] / 100), $lines));

        return array_values(array_filter(array_map(fn ($f) => ['description' => $f['nama'], 'qty' => 1, 'price' => round($base * $f['persen'] / 100), 'discount' => 0, 'tax' => $lines[0]['tax'] ?? null, 'tax_id' => $lines[0]['tax_id'] ?? null], $fees), fn ($f) => $f['price'] > 0));
    }

    protected static function pointValue(?Partner $partner, int $points): float
    {
        if ($points <= 0) {
            return 0;
        }
        if (! $partner || $partner->points < $points) {
            throw new BizException('Poin pelanggan tidak cukup.');
        }

        return $points * (float) Tenant::setting('loyalty.point_value', 0);
    }

    /**
     * $ref adalah nomor unik dari perangkat; kiriman ulang dengan nomor yang sama mengembalikan struk yang sudah ada.
     * $offline adalah waktu transaksi yang terjadi saat perangkat tidak tersambung.
     * $payments: [['cara' => 'tunai', 'jumlah' => 100000, 'ref' => null], ...]
     */
    public static function checkout(PosSession $session, array $cart, array $payments, ?int $partnerId = null, ?string $code = null, int $points = 0, string $note = '', ?string $ref = null, ?Carbon $offline = null, array $fees = []): array
    {
        Perm::authorize('pos', 'buat');
        if ($ref && $old = Document::where('client_ref', $ref)->first()) {
            return static::receipt($old);
        }
        if ($session->status !== 'buka' || (int) $session->user_id !== (int) auth()->id()) {
            throw new BizException('Buka shift dulu sebelum berjualan.');
        }

        return Once::run($session, function () use ($session, $cart, $payments, $partnerId, $code, $points, $note, $ref, $offline, $fees) {
            if ($ref && $old = Document::where('client_ref', $ref)->first()) {
                return static::receipt($old);
            }
            if ($session->status !== 'buka') {
                throw new BizException('Shift ini sudah ditutup.');
            }
            $partner = $partnerId ? Partner::lockForUpdate()->findOrFail($partnerId) : Partner::where('code', 'UMUM')->firstOrFail();
            $lines = static::lines($cart, $partner, $offline !== null);
            if (! $lines) {
                throw new BizException('Keranjang masih kosong.');
            }
            $register = $session->posRegister;
            $credit = in_array('tempo', array_column($payments, 'cara'), true);
            if ($credit && $partner->code === 'UMUM') {
                throw new BizException('Pilih pelanggan dulu untuk bayar nanti.');
            }
            $doc = DocumentService::create('faktur_jual', [
                'partner_id' => $partner->id, 'branch_id' => $register->branch_id, 'warehouse_id' => $register->warehouse_id, 'pos_session_id' => $session->id, 'channel' => 'pos', 'currency' => 'IDR',
                'update_stock' => true, 'tax_inclusive' => (bool) Tenant::setting('pos.tax_inclusive', false), 'promo_code' => $code ?: null, 'notes' => $note ?: null, 'meta' => $credit ? [] : ['pos' => true], 'client_ref' => $ref,
            ] + ($offline ? ['date' => $offline->format('Y-m-d')] : []), array_map(fn ($l) => collect($l)->except('product', 'tax', 'server')->all(), [...$lines, ...static::fees($fees, $lines)]));
            $names = $offline ? [] : DocumentService::applyPromo($doc, 'pos');
            if ($points > 0) {
                $doc->refresh()->update(['discount_amount' => $doc->discount_amount + static::pointValue($partner, $points)]);
            }
            $doc = DocumentService::submit($doc->refresh(), false);
            $points > 0 && DocumentService::points($partner, -$points, $doc, 'Ditukar di kasir '.$doc->number);

            $due = $doc->total;
            $paid = 0.0;
            $rows = [];
            foreach ($payments as $p) {
                $way = $p['cara'] ?? '';
                $amount = round((float) ($p['jumlah'] ?? 0), 2);
                if (! isset(self::METHODS[$way]) || $way === 'tempo' || $amount <= 0) {
                    continue;
                }
                $paid += $amount;
                // Selisih sen karena pembulatan rupiah ikut dianggap lunas.
                $use = $amount >= $due - 0.99 ? $due : $amount;
                if ($way !== 'tunai' && $amount > $due + 0.99) {
                    throw new BizException('Pembayaran non-tunai tidak boleh melebihi tagihan.');
                }
                if ($use > 0) {
                    $account = $way === 'tunai' ? $register->cash_account_id : ($register->bank_account_id ?: Account::where('subtype', 'bank')->value('id'));
                    PaymentService::post(PaymentService::create(['type' => 'terima', 'partner_id' => $partner->id, 'account_id' => $account, 'method' => $way, 'reference' => $p['ref'] ?? null, 'branch_id' => $register->branch_id, 'amount' => $use, 'date' => $offline ?? now()], [$doc->id => $use], false));
                    $due = round($due - $use, 2);
                }
                $rows[] = ['cara' => self::METHODS[$way], 'jumlah' => $amount];
            }
            // Uangnya sudah diterima saat luring; kekurangan karena pajak berubah tetap tercatat sebagai sisa tagihan.
            if ($due > 0.01 && ! $credit && ! $offline) {
                throw new BizException('Uang yang diterima masih kurang '.Rp::f($due).'.');
            }
            $session->update(['expected_cash' => static::summary($session)['laci']]);

            $doc->refresh()->update(['meta' => array_merge($doc->meta ?? [], ['struk' => ['bayar' => $rows, 'kembali' => max(0, round($paid - $doc->total)), 'promo' => $names]], $offline ? ['luring' => ['waktu' => $offline->toIso8601String(), 'beda_harga' => round(array_sum(array_map(fn ($l) => ($l['price'] - $l['server']) * $l['qty'], $lines)), 2)]] : [])]);

            return static::receipt($doc);
        });
    }

    public static function receipt(Document $doc): array
    {
        $c = Tenant::require();
        ['bayar' => $payments, 'kembali' => $change, 'promo' => $promo] = ($doc->meta['struk'] ?? []) + ['bayar' => [], 'kembali' => 0, 'promo' => []];

        return [
            'id' => $doc->id, 'toko' => $c->name, 'alamat' => trim($c->address.' '.$c->city), 'telepon' => $c->phone, 'nomor' => $doc->number, 'waktu' => (isset($doc->meta['luring']) ? Carbon::parse($doc->meta['luring']['waktu']) : $doc->created_at)->timezone(config('app.timezone'))->format('d/m/Y H:i'), 'kasir' => $doc->user?->name, 'pelanggan' => $doc->partner?->name,
            'baris' => $doc->lines()->with('unit')->get()->map(fn ($l) => ['nama' => $l->description, 'qty' => (float) $l->qty, 'satuan' => $l->unit?->name, 'harga' => (float) $l->price, 'disk' => (float) $l->discount, 'jumlah' => (float) $l->subtotal])->all(),
            'subtotal' => (float) $doc->subtotal, 'potongan' => (float) $doc->discount_total, 'pajak' => (float) $doc->tax_total, 'total' => (float) $doc->total, 'bayar' => $payments, 'kembali' => $change, 'sisa' => round($doc->total - $doc->paid, 2),
            'promo' => $promo, 'poin' => (int) ($doc->partner?->code === 'UMUM' ? 0 : $doc->partner?->points), 'pesan' => Tenant::setting('pos.footer', 'Terima kasih atas kunjungan Anda'), 'url' => route('dokumen.publik', $doc->token),
        ];
    }
}
