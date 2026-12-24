<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\Document;
use App\Models\DocumentLine;
use App\Models\Journal;
use App\Models\LoyaltyEntry;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\QualityCheck;
use App\Models\QualityPlan;
use App\Models\StockMove;
use App\Models\Tax;
use App\Support\Rp;
use App\Support\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Alur dokumen jual dan beli: hitung, ajukan, posting, lanjutkan, dan batalkan. */
class DocumentService
{
    public static function config(string $type): array
    {
        return config('erp.documents')[$type] ?? throw new BizException("Jenis dokumen $type tidak dikenal.");
    }

    public static function label(string $type): string
    {
        return static::config($type)['label'];
    }

    /** Buat dokumen dari data mentah (API, POS, toko online, langganan, MRP). */
    public static function create(string $type, array $attrs, array $lines): Document
    {
        return DB::transaction(function () use ($type, $attrs, $lines) {
            $partner = isset($attrs['partner_id']) ? Partner::find($attrs['partner_id']) : null;
            $doc = Document::create($attrs + [
                'type' => $type, 'date' => now(), 'status' => 'draft', 'user_id' => auth()->id(),
                'warehouse_id' => StockService::defaultWarehouse(),
                'currency' => $partner->currency ?? 'IDR',
                'salesperson_id' => $partner?->salesperson_id,
            ]);
            foreach (array_values($lines) as $i => $line) {
                $doc->lines()->create(static::fillLine($doc, $line) + ['position' => $i]);
            }

            return static::recalc($doc->refresh());
        });
    }

    /** Lengkapi baris dari produk: satuan, harga, pajak, keterangan. */
    public static function fillLine(Document $doc, array $line): array
    {
        $product = isset($line['product_id']) ? Product::find($line['product_id']) : null;
        if ($product) {
            $sell = static::config($doc->type)['side'] === 'jual';
            $line['description'] ??= $product->name;
            $line['unit_id'] ??= $product->unit_id;
            $line['factor'] ??= static::factor($product, $line['unit_id']);
            if (! array_key_exists('tax_id', $line)) {
                $line['tax_id'] = $sell ? $product->tax_id : $product->purchase_tax_id;
            }
            if (! isset($line['price'])) {
                $price = $sell ? PriceService::price($product, $doc->partner, ($line['qty'] ?? 1) * $line['factor'], $doc->date) : ['price' => $product->cost, 'discount' => 0];
                $line['price'] = round($price['price'] * $line['factor'], 2);
                $line['discount'] ??= $price['discount'];
            }
        }

        return $line;
    }

    public static function factor(Product $product, ?int $unitId): float
    {
        if (! $unitId || $unitId == $product->unit_id) {
            return 1.0;
        }

        return (float) ($product->units()->where('unit_id', $unitId)->value('factor') ?? 1);
    }

    /** Hitung ulang subtotal, diskon, uang muka, pajak, dan total. */
    public static function recalc(Document $doc): Document
    {
        $lines = $doc->lines()->with('tax', 'product')->get();
        foreach ($lines as $line) {
            // Isi satuan selalu diambil dari data produk, bukan dari formulir.
            $line->product && $line->factor = static::factor($line->product, $line->unit_id);
        }
        $sum = static::totals($lines->map(fn ($l) => ['qty' => $l->qty, 'price' => $l->price, 'discount' => $l->discount, 'tax' => $l->tax])->all(), [
            'tax_inclusive' => $doc->tax_inclusive, 'discount_amount' => $doc->discount_amount, 'dp_applied' => $doc->dp_applied, 'shipping' => $doc->shipping,
        ]);
        foreach ($lines as $i => $line) {
            $line->update($sum['lines'][$i]);
        }
        $doc->fill(collect($sum)->except('lines')->all());
        if (! $doc->due_date && in_array($doc->type, ['faktur_jual', 'faktur_beli'], true)) {
            $doc->due_date = $doc->date->copy()->addDays((int) ($doc->partner->term_days ?? 0));
        }
        $doc->rate = $doc->currency === 'IDR' ? 1 : ($doc->rate && $doc->rate != 1 ? $doc->rate : PriceService::rate($doc->currency, $doc->date));
        $doc->save();

        return $doc->setRelation('lines', $lines);
    }

    /** Perhitungan murni, dipakai juga untuk pratinjau di formulir. */
    public static function totals(array $lines, array $opt = []): array
    {
        $inclusive = (bool) ($opt['tax_inclusive'] ?? false);
        $gross = array_map(fn ($l) => round((float) $l['qty'] * (float) $l['price'] * (1 - (float) ($l['discount'] ?? 0) / 100), 2), $lines);
        $subtotal = array_sum($gross);
        $cut = min((float) ($opt['discount_amount'] ?? 0), $subtotal);
        $rate = fn ($line) => ($line['tax'] ?? null) instanceof Tax ? $line['tax']->rate / 100 * $line['tax']->dpp_factor : 0.0;
        // Uang muka selalu bernilai tanpa pajak, jadi harga yang sudah termasuk pajak dikeluarkan pajaknya dulu.
        $bare = [];
        foreach ($lines as $i => $line) {
            $base = $gross[$i] - ($subtotal > 0 ? $cut * $gross[$i] / $subtotal : 0);
            $bare[$i] = $inclusive ? $base / (1 + $rate($line)) : $base;
        }
        $bareTotal = array_sum($bare);
        $dp = round(min((float) ($opt['dp_applied'] ?? 0), $bareTotal), 2);
        $out = [];
        $dppTotal = $taxTotal = 0.0;
        $net = 0.0;
        foreach ($lines as $i => $line) {
            $share = $subtotal > 0 ? $gross[$i] / $subtotal : 0;
            $base = $gross[$i] - $cut * $share;          // setelah diskon dokumen
            $effective = $rate($line);
            // Uang muka sudah dipajaki lebih dulu.
            $taxable = $dp > 0 ? $bare[$i] - $dp * ($bareTotal > 0 ? $bare[$i] / $bareTotal : 0) : $base;
            if ($inclusive && $effective > 0 && $dp > 0) {
                $taxAmount = round($taxable * $effective, 2);
                $lineNet = round($bare[$i], 2);
            } elseif ($inclusive && $effective > 0) {
                $taxAmount = round($taxable - $taxable / (1 + $effective), 2);
                $lineNet = round($base - $taxAmount, 2);
                $taxable -= $taxAmount;
            } else {
                $taxAmount = round($taxable * $effective, 2);
                $lineNet = round($base, 2);
            }
            $out[] = ['subtotal' => $gross[$i], 'tax_amount' => $taxAmount, 'total' => $lineNet];
            $net += $lineNet;
            $taxTotal += $taxAmount;
            $dppTotal += $effective > 0 ? $taxable : 0;
        }
        $shipping = (float) ($opt['shipping'] ?? 0);

        return [
            'lines' => $out,
            'subtotal' => round($subtotal, 2),
            'discount_total' => round($cut, 2),
            'dp_applied' => round($dp, 2),
            'dpp' => round($dppTotal, 2),
            'tax_total' => round($taxTotal, 2),
            'total' => round($net - $dp + $taxTotal + $shipping, 2),
        ];
    }

    /** Ajukan: periksa aturan, minta persetujuan bila perlu, selain itu langsung posting. */
    public static function submit(Document $doc, bool $approval = true): Document
    {
        if (! in_array($doc->status, ['draft', 'ditolak'], true)) {
            throw new BizException('Dokumen ini sudah diproses.');
        }
        static::recalc($doc);
        static::validate($doc);
        if ($approval && ApprovalService::request($doc, $doc->type, $doc->total * $doc->rate)) {
            $doc->update(['status' => 'menunggu']);

            return $doc;
        }

        return static::confirm($doc);
    }

    protected static function validate(Document $doc): void
    {
        if ($doc->lines->isEmpty()) {
            throw new BizException('Isi minimal satu baris barang atau jasa.');
        }
        $side = static::config($doc->type)['side'];
        if (! $doc->partner_id && ! in_array($doc->type, ['permintaan_beli', 'rfq'], true)) {
            throw new BizException($side === 'jual' ? 'Pilih pelanggan dulu.' : 'Pilih pemasok dulu.');
        }
        if ($doc->partner?->is_blocked) {
            throw new BizException("{$doc->partner->name} masuk daftar hitam".($doc->partner->block_reason ? ": {$doc->partner->block_reason}" : '').'.');
        }
        foreach ($doc->lines as $line) {
            if ($line->qty <= 0) {
                throw new BizException('Jumlah barang harus lebih dari nol.');
            }
            if ($line->product?->consignor_id && in_array($doc->type, ['pesanan_beli', 'penerimaan', 'faktur_beli'], true)) {
                throw new BizException("{$line->product->name} adalah barang titipan. Catat lewat Persediaan > Konsinyasi.");
            }
            $min = (float) ($line->product->min_price ?? 0) * $line->factor;
            if ($min > 0 && in_array($doc->type, ['pesanan_jual', 'faktur_jual'], true) && ! $doc->is_dp
                && round($line->subtotal / $line->qty, 2) < $min && ! Tenant::setting('sales.allow_below_min', false)) {
                throw new BizException("Harga {$line->product->name} di bawah harga minimum ".Rp::f($min).'.');
            }
        }
        if (in_array($doc->type, ['pesanan_jual', 'faktur_jual'], true) && ($doc->partner->credit_limit ?? 0) > 0 && empty($doc->meta['pos'])) {
            $used = static::exposure($doc->partner_id, $doc->id);
            $already = $doc->type === 'faktur_jual' && $doc->source?->type === 'pesanan_jual';
            if (! $already && $used + $doc->total * $doc->rate > $doc->partner->credit_limit) {
                throw new BizException("Limit kredit {$doc->partner->name} terlampaui: terpakai ".Rp::f($used).' dari '.Rp::f($doc->partner->credit_limit).'.');
            }
        }
        if (in_array($doc->type, ['permintaan_beli', 'pesanan_beli'], true)) {
            BudgetService::check($doc);
        }
        if ($doc->type === 'faktur_beli') {
            static::threeWayMatch($doc);
        }
    }

    /** Piutang berjalan ditambah pesanan yang belum ditagih. */
    public static function exposure(int $partnerId, ?int $exceptId = null): float
    {
        $open = Document::where('partner_id', $partnerId)->where('type', 'faktur_jual')->whereIn('status', ['terbuka'])
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->sum(DB::raw('(total - paid) * rate'));
        $orders = DB::table('document_lines as l')->join('documents as d', 'd.id', '=', 'l.document_id')
            ->where('d.company_id', Tenant::id())->where('d.partner_id', $partnerId)->where('d.type', 'pesanan_jual')->where('d.status', 'terbuka')
            ->when($exceptId, fn ($q) => $q->where('d.id', '!=', $exceptId))
            ->where('l.qty', '>', 0)->sum(DB::raw('(l.total + l.tax_amount) * (l.qty - l.qty_billed) / l.qty * d.rate'));

        return round((float) $open + (float) $orders, 2);
    }

    /** Cocokkan faktur beli dengan pesanan dan penerimaan; beda di luar toleransi ditandai atau ditolak. */
    protected static function threeWayMatch(Document $doc): void
    {
        $issues = [];
        $tolerance = (float) Tenant::setting('purchase.price_tolerance', 2);
        foreach ($doc->lines as $line) {
            $src = $line->sourceLine;
            if (! $src) {
                continue;
            }
            $order = $src->document->type === 'penerimaan' ? $src->sourceLine : $src;
            if ($order && $order->price > 0 && abs($line->price - $order->price) / $order->price * 100 > $tolerance) {
                $issues[] = "Harga {$line->description}: faktur ".Rp::f($line->price).', pesanan '.Rp::f($order->price);
            }
            if ($line->product?->type === 'stok') {
                $received = $src->document->type === 'penerimaan' ? $src->qty - $src->qty_billed : $src->qty_done - $src->qty_billed;
                if ($line->qty > $received + 0.0001) {
                    $issues[] = "Jumlah {$line->description}: ditagih ".Rp::n($line->qty, 4).', diterima '.Rp::n(max(0, $received), 4);
                }
            }
        }
        $doc->meta = array_merge($doc->meta ?? [], ['match' => $issues]);
        $doc->save();
        if ($issues && Tenant::setting('purchase.strict_match', false)) {
            throw new BizException('Faktur tidak cocok dengan pesanan/penerimaan. '.implode('; ', $issues).'.');
        }
    }

    /** Posting dokumen: stok, jurnal, dan pemenuhan dokumen asal. */
    public static function confirm(Document $doc): Document
    {
        return DB::transaction(function () use ($doc) {
            // Dokumen asal ikut dikunci supaya dua dokumen lanjutan tidak memakai sisa yang sama.
            $origins = DocumentLine::whereIn('id', DocumentLine::where('document_id', $doc->id)->whereNotNull('source_line_id')->pluck('source_line_id'))->pluck('document_id')->push($doc->source_id)->filter()->unique();
            $origins = $origins->merge(Document::whereIn('id', $origins)->whereNotNull('source_id')->pluck('source_id'))->unique()->sort()->values();
            $origins->isNotEmpty() && Document::whereIn('id', $origins)->orderBy('id')->lockForUpdate()->get(['id']);
            $doc = Document::lockForUpdate()->with(['lines.product.category', 'lines.tax', 'partner', 'source'])->findOrFail($doc->id);
            if (! in_array($doc->status, ['draft', 'menunggu', 'ditolak'], true)) {
                throw new BizException('Dokumen ini sudah diproses.');
            }
            in_array($doc->type, ['faktur_jual', 'faktur_beli'], true) && ! $doc->is_dp && static::assertBillable($doc);
            $status = 'terbuka';
            switch ($doc->type) {
                case 'pengiriman':
                    static::ship($doc);
                    $status = 'selesai';
                    break;
                case 'penerimaan':
                    static::receive($doc);
                    $status = 'selesai';
                    break;
                case 'faktur_jual':
                    static::postSalesInvoice($doc);
                    break;
                case 'retur_jual':
                    static::postSalesReturn($doc);
                    $status = 'selesai';
                    break;
                case 'faktur_beli':
                    static::postBill($doc);
                    break;
                case 'retur_beli':
                    static::postPurchaseReturn($doc);
                    $status = 'selesai';
                    break;
            }
            $doc->update(['status' => $status, 'posted_at' => now()]);
            static::syncSource($doc, +1);
            static::refreshPaid($doc);
            AutomationService::fire($doc, 'diposting');

            return $doc;
        });
    }

    /** Faktur tidak boleh menagih lebih dari sisa dokumen asalnya, dan uang muka tidak boleh dipakai dua kali. */
    protected static function assertBillable(Document $doc): void
    {
        foreach ($doc->lines->whereNotNull('source_line_id')->groupBy('source_line_id') as $lines) {
            $src = $lines->first()->sourceLine;
            if (! $src) {
                continue;
            }
            $via = $src->document->type;
            $left = $src->qty - $src->qty_billed;
            if (in_array($via, ['pengiriman', 'penerimaan'], true) && $src->sourceLine) {
                $left = min($left, static::unbilled($src->sourceLine, $via));
            }
            if ($lines->sum('qty') > $left + 0.0001) {
                throw new BizException("{$src->description} sudah ditagih. Sisa yang bisa ditagih ".Rp::n(max(0, $left), 4).'.');
            }
        }
        if ($doc->dp_applied > 0 && (! $doc->source || static::downPaymentBalance($doc->source) < -0.01)) {
            throw new BizException('Uang muka yang dipakai melebihi uang muka pesanan ini.');
        }
    }

    /** Baris ini sudah bergerak lewat surat jalan atau penerimaan, jadi faktur tidak memindahkan stoknya lagi. */
    protected static function moved(DocumentLine $line): bool
    {
        return in_array($line->sourceLine?->document?->type, ['pengiriman', 'penerimaan'], true);
    }

    protected static function journalAttrs(Document $doc, string $text): array
    {
        return [
            'date' => $doc->date, 'type' => 'dokumen', 'description' => $text.' '.$doc->number.($doc->partner ? ' - '.$doc->partner->name : ''),
            'partner_id' => $doc->partner_id, 'branch_id' => $doc->branch_id, 'cost_center_id' => $doc->cost_center_id, 'project_id' => $doc->project_id,
            'currency' => $doc->currency === 'IDR' ? null : $doc->currency,
        ];
    }

    protected static function dims(DocumentLine $line): array
    {
        return ['cost_center_id' => $line->cost_center_id, 'project_id' => $line->project_id];
    }

    protected static function stockOpt(Document $doc, DocumentLine $line, string $kind): array
    {
        return ['date' => $doc->date, 'source' => $doc, 'kind' => $kind, 'description' => $doc->number, 'lot_number' => $line->lot_number, 'expired_at' => $line->expired_at, 'location_id' => $line->location_id, 'partner_id' => $doc->partner_id];
    }

    protected static function warehouse(Document $doc): int
    {
        return $doc->warehouse_id ?: throw new BizException('Pilih gudang dulu.');
    }

    /** Barang keluar ke pelanggan: persediaan berkurang, HPP diakui. */
    protected static function ship(Document $doc): void
    {
        $lines = [];
        foreach ($doc->lines as $line) {
            if (! $line->product || ! in_array($line->product->type, ['stok', 'paket'], true) || ($doc->type === 'faktur_jual' && static::moved($line))) {
                continue;
            }
            $src = $line->sourceLine;
            if ($src && $line->qty > $src->qty - $src->qty_done + 0.0001) {
                throw new BizException("Jumlah kirim {$line->description} melebihi sisa pesanan.");
            }
            $qty = $line->qty * $line->factor;
            $cost = StockService::out($line->product, static::warehouse($doc), $qty, static::stockOpt($doc, $line, 'kirim'));
            $line->update(['cost' => $qty ? $cost / $qty : 0, 'cost_total' => $cost]);
            $lines[] = [$line->product->category?->cogs_account_id ?: 'hpp', $cost, 0, static::dims($line)];
            $lines[] = [StockService::inventoryAccount($line->product), 0, $cost, static::dims($line)];
        }
        $journal = Ledger::post(static::journalAttrs($doc, 'HPP'), $lines, $doc);
        if ($doc->type === 'pengiriman') {
            $doc->journal_id = $journal?->id;
        }
    }

    /** Barang masuk dari pemasok: persediaan bertambah, hutang barang belum ditagih. */
    protected static function receive(Document $doc): void
    {
        $lines = [];
        foreach ($doc->lines as $line) {
            if (! $line->product || $line->product->type !== 'stok') {
                continue;
            }
            $src = $line->sourceLine;
            $over = (float) Tenant::setting('purchase.over_receive', 0);
            if ($src && $line->qty > ($src->qty - $src->qty_done) * (1 + $over / 100) + 0.0001) {
                throw new BizException("Jumlah terima {$line->description} melebihi sisa pesanan.");
            }
            $qty = $line->qty * $line->factor;
            $value = round($line->total * $doc->rate, 2);
            StockService::in($line->product, static::warehouse($doc), $qty, $qty ? $value / $qty : 0, static::stockOpt($doc, $line, 'terima'));
            $line->update(['cost' => $qty ? $value / $qty : 0, 'cost_total' => $value]);
            $lines[] = [StockService::inventoryAccount($line->product), $value, 0, static::dims($line)];
            $lines[] = ['barang_belum_ditagih', 0, $value, static::dims($line)];
            if ($line->product->qc_required) {
                $plan = QualityPlan::where('stage', 'masuk')->where('is_active', true)->where(fn ($q) => $q->where('product_id', $line->product_id)->orWhereNull('product_id'))->orderByDesc('product_id')->first();
                QualityCheck::create([
                    'stage' => 'masuk', 'product_id' => $line->product_id, 'quality_plan_id' => $plan?->id, 'qty' => $qty, 'lot_number' => $line->lot_number,
                    'source_type' => Document::class, 'source_id' => $doc->id, 'results' => collect($plan->parameters ?? [])->map(fn ($p) => $p + ['hasil' => null])->all(),
                ]);
            }
        }
        $doc->journal_id = Ledger::post(static::journalAttrs($doc, 'Penerimaan'), $lines, $doc)?->id;
    }

    protected static function postSalesInvoice(Document $doc): void
    {
        $r = $doc->rate;
        $lines = [['piutang', $doc->total * $r, 0, ['fc_amount' => $doc->currency === 'IDR' ? null : $doc->total]]];
        if ($doc->dp_applied > 0) {
            $lines[] = ['uang_muka_penjualan', $doc->dp_applied * $r, 0];
        }
        // Tagihan kontrak tidak langsung menjadi pendapatan; pengakuannya mengikuti pemenuhan janji (PSAK 115).
        if ($contract = RevenueService::forInvoice($doc)) {
            array_push($lines, ...RevenueService::invoice($contract, $doc, round($doc->lines->sum('total') * $r, 2)));
        }
        foreach ($doc->lines as $line) {
            $income = $doc->is_dp ? 'uang_muka_penjualan'
                : ($line->account_id ?: ($line->product?->category?->income_account_id ?: (($line->product?->type ?? 'jasa') === 'jasa' ? 'pendapatan_jasa' : 'penjualan')));
            $contract || $lines[] = [$income, 0, $line->total * $r, static::dims($line)];
            if ($line->tax_amount) {
                $lines[] = [$line->tax->sales_account_id ?: 'ppn_keluaran', 0, $line->tax_amount * $r];
            }
        }
        if ($doc->shipping) {
            $lines[] = ['pendapatan_ongkir', 0, $doc->shipping * $r];
        }
        $doc->journal_id = Ledger::post(static::journalAttrs($doc, 'Faktur penjualan'), $lines, $doc)?->id;
        if ($doc->update_stock && ! $doc->is_dp) {
            static::ship($doc);
        }
        static::earnPoints($doc);
    }

    protected static function earnPoints(Document $doc): void
    {
        $per = (float) Tenant::setting('loyalty.spend_per_point', 0);
        if ($per > 0 && $doc->partner && $doc->partner->code !== 'UMUM' && ! $doc->is_dp) {
            $points = (int) floor($doc->total * $doc->rate / $per);
            if ($points > 0) {
                static::points($doc->partner, $points, $doc, 'Belanja '.$doc->number);
            }
        }
    }

    public static function points(Partner $partner, int $points, ?Document $doc, string $why): void
    {
        LoyaltyEntry::create(['partner_id' => $partner->id, 'document_id' => $doc?->id, 'points' => $points, 'description' => $why]);
        Partner::withoutGlobalScopes()->whereKey($partner->id)->increment('points', $points);
        $partner->refresh();
    }

    protected static function postSalesReturn(Document $doc): void
    {
        $r = $doc->rate;
        $lines = [['piutang', 0, $doc->total * $r]];
        foreach ($doc->lines as $line) {
            $src = $line->sourceLine;
            if ($src && $line->qty > $src->qty - $src->qty_done + 0.0001) {
                throw new BizException("Jumlah retur {$line->description} melebihi jumlah di faktur.");
            }
            $lines[] = ['retur_penjualan', $line->total * $r, 0, static::dims($line)];
            if ($line->tax_amount) {
                $lines[] = [$line->tax->sales_account_id ?: 'ppn_keluaran', $line->tax_amount * $r, 0];
            }
            if (in_array($line->product?->type, ['stok', 'paket'], true) && ($doc->meta['restock'] ?? true)) {
                $qty = $line->qty * $line->factor;
                $value = 0.0;
                $items = $line->product->type === 'stok' ? [[$line->product, $qty]] : $line->product->kits()->with('component')->get()->map(fn ($k) => [$k->component, $qty * $k->qty])->all();
                foreach ($items as [$item, $count]) {
                    $was = static::shippedMove($src, $item->id);
                    $unit = ($line->product->type === 'stok' ? static::originalCost($src) : null) ?? ($was ? (float) $was->unit_cost : null) ?? $item->cost;
                    $opt = static::stockOpt($doc, $line, 'retur_jual');
                    $opt['lot_number'] = $opt['lot_number'] ?: $was?->lot?->number;
                    $value += StockService::in($item, static::warehouse($doc), $count, $unit, $opt);
                }
                $line->update(['cost' => $qty ? $value / $qty : 0, 'cost_total' => $value]);
                $lines[] = [StockService::inventoryAccount($line->product), $value, 0];
                $lines[] = [$line->product->category?->cogs_account_id ?: 'hpp', 0, $value];
            }
        }
        $doc->journal_id = Ledger::post(static::journalAttrs($doc, 'Retur penjualan'), $lines, $doc)?->id;
    }

    /** Gerakan stok saat barang ini dulu dikirim. */
    protected static function shippedMove(?DocumentLine $line, int $productId): ?StockMove
    {
        if (! $line) {
            return null;
        }
        $docs = collect([$line->document_id, $line->sourceLine?->document_id]);
        $line->source_line_id && $docs = $docs->merge(DocumentLine::where('source_line_id', $line->source_line_id)->whereHas('document', fn ($q) => $q->where('type', 'pengiriman'))->pluck('document_id'));

        return StockMove::with('lot')->where('source_type', Document::class)->whereIn('source_id', $docs->filter()->unique())->where('product_id', $productId)->where('qty', '<', 0)->orderBy('id')->first();
    }

    /** HPP asli dari faktur atau surat jalan yang menjadi asal retur. */
    protected static function originalCost(?DocumentLine $line): ?float
    {
        if (! $line) {
            return null;
        }
        if ($line->cost > 0) {
            return (float) $line->cost;
        }
        if ($line->sourceLine?->document->type === 'pengiriman') {
            return (float) $line->sourceLine->cost ?: null;
        }
        $shipped = $line->source_line_id
            ? DocumentLine::where('source_line_id', $line->source_line_id)->where('cost', '>', 0)->whereHas('document', fn ($q) => $q->where('type', 'pengiriman'))->value('cost')
            : null;

        return $shipped ? (float) $shipped : null;
    }

    protected static function postBill(Document $doc): void
    {
        $r = $doc->rate;
        $lines = [['hutang', 0, $doc->total * $r, ['fc_amount' => $doc->currency === 'IDR' ? null : -$doc->total]]];
        foreach ($doc->lines as $line) {
            $value = round($line->total * $r, 2);
            $stock = $line->product?->type === 'stok';
            if ($doc->is_dp) {
                $lines[] = ['uang_muka_pembelian', $value, 0];
            } elseif ($stock && $doc->update_stock && ! static::moved($line)) {
                $qty = $line->qty * $line->factor;
                StockService::in($line->product, static::warehouse($doc), $qty, $qty ? $value / $qty : 0, static::stockOpt($doc, $line, 'terima'));
                $line->update(['cost' => $qty ? $value / $qty : 0, 'cost_total' => $value]);
                $lines[] = [StockService::inventoryAccount($line->product), $value, 0, static::dims($line)];
            } elseif ($stock) {
                $src = $line->sourceLine;
                if ($src?->document->type === 'penerimaan') {
                    $received = round($src->cost * $line->qty * $line->factor, 2);
                    $lines[] = ['barang_belum_ditagih', $received, 0];
                    $lines[] = ['selisih_harga_beli', round($value - $received, 2), 0];
                } else {
                    $lines[] = ['barang_belum_ditagih', $value, 0];
                }
            } else {
                $lines[] = [$line->account_id ?: ($line->product?->category?->cogs_account_id ?: 'beban_umum'), $value, 0, static::dims($line)];
            }
            if ($line->tax_amount) {
                $lines[] = [$line->tax->purchase_account_id ?: 'ppn_masukan', $line->tax_amount * $r, 0];
            }
        }
        if ($doc->dp_applied > 0) {
            $lines[] = ['uang_muka_pembelian', 0, $doc->dp_applied * $r];
        }
        if ($doc->shipping) {
            $lines[] = ['beban_umum', $doc->shipping * $r, 0, ['description' => 'Ongkos kirim '.$doc->number]];
        }
        $doc->journal_id = Ledger::post(static::journalAttrs($doc, 'Faktur pembelian'), $lines, $doc)?->id;
    }

    protected static function postPurchaseReturn(Document $doc): void
    {
        $r = $doc->rate;
        $lines = [['hutang', $doc->total * $r, 0]];
        foreach ($doc->lines as $line) {
            $src = $line->sourceLine;
            if ($src && $line->qty > $src->qty - $src->qty_done + 0.0001) {
                throw new BizException("Jumlah retur {$line->description} melebihi jumlah asal.");
            }
            $value = round($line->total * $r, 2);
            if ($line->product?->type === 'stok') {
                $qty = $line->qty * $line->factor;
                $cost = StockService::out($line->product, static::warehouse($doc), $qty, static::stockOpt($doc, $line, 'retur_beli'));
                $line->update(['cost' => $qty ? $cost / $qty : 0, 'cost_total' => $cost]);
                $lines[] = [StockService::inventoryAccount($line->product), 0, $cost];
                $lines[] = ['selisih_harga_beli', 0, round($value - $cost, 2)];
            } else {
                $lines[] = [$line->account_id ?: 'beban_umum', 0, $value];
            }
            if ($line->tax_amount) {
                $lines[] = [$line->tax->purchase_account_id ?: 'ppn_masukan', 0, $line->tax_amount * $r];
            }
        }
        $doc->journal_id = Ledger::post(static::journalAttrs($doc, 'Retur pembelian'), $lines, $doc)?->id;
    }

    /** Perbarui jumlah terpenuhi/ditagih di dokumen asal, lalu tutup bila sudah lengkap. */
    protected static function syncSource(Document $doc, int $sign): void
    {
        $touched = [];
        foreach ($doc->lines()->with('sourceLine.document', 'sourceLine.sourceLine')->get() as $line) {
            $src = $line->sourceLine;
            if (! $src) {
                continue;
            }
            $delta = $sign * $line->qty;
            if (in_array($doc->type, ['faktur_jual', 'faktur_beli'], true) && ! $doc->is_dp) {
                $src->increment('qty_billed', $delta);
                if (in_array($src->document->type, ['pengiriman', 'penerimaan'], true) && $src->sourceLine) {
                    $src->sourceLine->increment('qty_billed', $delta);
                    $touched[$src->sourceLine->document_id] = true;
                }
                if ($doc->update_stock && ! static::moved($line)) {
                    $src->increment('qty_done', $delta);
                }
            } elseif (! $doc->is_dp) {
                $src->increment('qty_done', $delta);
            }
            $touched[$src->document_id] = true;
        }
        foreach (Document::with('lines.product')->findMany(array_keys($touched)) as $source) {
            if (! in_array($source->status, ['terbuka', 'selesai'], true) || ! in_array($source->type, ['penawaran', 'pesanan_jual', 'pesanan_beli', 'permintaan_beli', 'rfq'], true)) {
                continue;
            }
            $done = $source->lines->every(function ($l) use ($source) {
                if (in_array($source->type, ['penawaran', 'permintaan_beli', 'rfq'], true)) {
                    return max($l->qty_done, $l->qty_billed) >= $l->qty - 0.0001;
                }
                $goods = in_array($l->product?->type, ['stok', 'paket'], true);

                return $l->qty_billed >= $l->qty - 0.0001 && (! $goods || $l->qty_done >= $l->qty - 0.0001);
            });
            $source->update(['status' => $done ? 'selesai' : 'terbuka']);
        }
    }

    /** Jumlah terbayar = alokasi pembayaran + retur yang memotong faktur. */
    public static function refreshPaid(Document $doc): void
    {
        if (in_array($doc->type, ['retur_jual', 'retur_beli'], true) && $doc->source) {
            $invoice = $doc->source;
            $invoice = in_array($invoice->type, ['faktur_jual', 'faktur_beli'], true) ? $invoice : null;
            $invoice && static::refreshPaid($invoice);

            return;
        }
        if (! in_array($doc->type, ['faktur_jual', 'faktur_beli'], true)) {
            return;
        }
        $paid = (float) DB::table('payment_allocations as a')->join('payments as p', 'p.id', '=', 'a.payment_id')
            ->where('a.document_id', $doc->id)->where('p.status', 'posted')->sum('a.amount');
        $returns = Document::where('source_id', $doc->id)->whereIn('type', ['retur_jual', 'retur_beli'])->where('status', 'selesai')->get();
        $left = max(0, $doc->total - $paid);
        foreach ($returns as $return) {
            $use = min($left, $return->total);
            $return->paid != $use && $return->update(['paid' => $use]);
            $left -= $use;
            $paid += $use;
        }
        $doc->paid = round($paid, 2);
        if (in_array($doc->status, ['terbuka', 'selesai'], true)) {
            $doc->status = $doc->paid >= $doc->total - 0.01 ? 'selesai' : 'terbuka';
        }
        $doc->save();
    }

    /** Buat dokumen lanjutan dengan sisa jumlah yang belum dipenuhi. */
    public static function convert(Document $source, string $to, array $attrs = [], ?array $only = null): Document
    {
        if (! in_array($to, static::config($source->type)['to'], true)) {
            throw new BizException(static::label($source->type).' tidak bisa dilanjutkan ke '.static::label($to).'.');
        }
        if (! in_array($source->status, ['terbuka', 'selesai'], true)) {
            throw new BizException('Posting dulu dokumen ini sebelum dilanjutkan.');
        }
        if (in_array($source->type, ['pesanan_beli', 'pesanan_jual'], true) && in_array($to, ['faktur_beli', 'faktur_jual'], true)) {
            $lines = static::billable($source, $source->type === 'pesanan_beli' ? 'penerimaan' : 'pengiriman');
        } else {
            $lines = $source->lines()->with('product')->get()->map(function ($l) use ($source, $to) {
                $left = match (true) {
                    in_array($to, ['faktur_jual', 'faktur_beli'], true) => $l->qty - max($l->qty_billed, $source->type === 'penawaran' ? $l->qty_done : 0),
                    default => $l->qty - $l->qty_done,
                };
                if (in_array($source->type, ['pengiriman', 'penerimaan'], true) && in_array($to, ['faktur_jual', 'faktur_beli'], true) && $l->sourceLine) {
                    $left = min($left, static::unbilled($l->sourceLine, $source->type));
                }
                if (in_array($to, ['pengiriman', 'penerimaan'], true) && ! in_array($l->product?->type, ['stok', 'paket'], true)) {
                    $left = 0;
                }

                return [$l, round($left, 4)];
            });
        }
        $lines = $lines->filter(fn ($x) => $x[1] > 0.0001 && (! $only || isset($only[$x[0]->id])));
        if ($lines->isEmpty()) {
            throw new BizException('Semua barang di dokumen ini sudah diproses.');
        }
        $sell = static::config($source->type)['side'] === static::config($to)['side'];

        return DB::transaction(function () use ($source, $to, $attrs, $lines, $only, $sell) {
            $full = $lines->every(fn ($x) => abs($x[1] - $x[0]->qty) < 0.0001) && $lines->count() === $source->lines()->count();
            $dp = in_array($to, ['faktur_jual', 'faktur_beli'], true) ? static::openDownPayment($source) : 0;
            $copy = ['partner_id', 'branch_id', 'warehouse_id', 'currency', 'rate', 'tax_inclusive', 'project_id', 'cost_center_id', 'salesperson_id', 'reference', 'ship_address', 'terms'];
            $head = collect($source->only($copy))->when(! $sell, fn ($c) => $c->except(['partner_id', 'salesperson_id', 'tax_inclusive', 'currency', 'rate']))->all();
            $new = static::create($to, $attrs + $head + [
                'source_id' => $source->id,
                'discount_amount' => $full && $sell ? $source->discount_amount : ($sell && $source->subtotal > 0
                    ? round($source->discount_amount * $lines->sum(fn ($x) => $x[0]->subtotal * $x[1] / $x[0]->qty) / $source->subtotal, 2) : 0),
                'shipping' => $full && $sell && ! in_array($to, ['pengiriman', 'penerimaan'], true) ? $source->shipping : 0,
                'dp_applied' => $dp,
            ], $lines->map(function ($x) use ($only, $sell) {
                [$l, $left] = $x;
                $base = $l->only(['product_id', 'description', 'unit_id', 'factor', 'account_id', 'cost_center_id', 'project_id', 'lot_number', 'expired_at'])
                    + ['qty' => isset($only[$l->id]) ? min($left, (float) $only[$l->id]) : $left, 'source_line_id' => $sell ? $l->id : null];

                return $sell ? $base + ['price' => $l->price, 'discount' => $l->discount, 'tax_id' => $l->tax_id] : $base;
            })->values()->all());

            return $new;
        });
    }

    /** Sisa pesanan yang belum difakturkan, supaya faktur di muka tidak ditagih lagi lewat surat jalan. */
    protected static function unbilled(DocumentLine $orderLine, string $via): float
    {
        $moved = (float) DocumentLine::where('source_line_id', $orderLine->id)->whereHas('document', fn ($q) => $q->where('type', $via)->where('status', 'selesai'))->sum('qty');

        return max(0, round(max($orderLine->qty, $moved) - $orderLine->qty_billed, 4));
    }

    /** Baris yang boleh ditagih: dari surat jalan/penerimaan yang belum ditagih, atau langsung dari pesanan. */
    protected static function billable(Document $order, string $via): Collection
    {
        $out = collect();
        foreach ($order->lines()->with('product')->get() as $line) {
            $moves = DocumentLine::where('source_line_id', $line->id)->whereHas('document', fn ($q) => $q->where('type', $via)->where('status', 'selesai'))->with('product')->get();
            $viaQty = 0;
            $room = static::unbilled($line, $via);
            foreach ($moves as $m) {
                $open = min($m->qty - $m->qty_billed, $room - $viaQty);
                if ($open > 0.0001) {
                    $out->push([$m, round($open, 4)]);
                    $viaQty += $open;
                }
            }
            $left = $line->qty - $line->qty_billed - $viaQty;
            $goods = in_array($line->product?->type, ['stok', 'paket'], true);
            // Barang yang belum datang tidak ikut ditagih, kecuali belum ada penerimaan sama sekali.
            if ($left > 0.0001 && (! $goods || $moves->isEmpty())) {
                $out->push([$line, round($left, 4)]);
            }
        }

        return $out;
    }

    /** Uang muka (tanpa pajak) yang sudah difakturkan untuk pesanan ini dan belum dipakai. */
    public static function openDownPayment(Document $order): float
    {
        return max(0, static::downPaymentBalance($order));
    }

    protected static function downPaymentBalance(Document $order): float
    {
        $order = $order->type === 'pengiriman' || $order->type === 'penerimaan' ? ($order->source ?? $order) : $order;
        $dp = (float) Document::where('source_id', $order->id)->where('is_dp', true)->whereIn('status', ['terbuka', 'selesai'])->sum('dpp');
        $dp = $dp ?: Document::where('source_id', $order->id)->where('is_dp', true)->whereIn('status', ['terbuka', 'selesai'])->sum('subtotal');
        $ids = Document::where('source_id', $order->id)->pluck('id')->push($order->id);
        $used = Document::whereIn('source_id', $ids)->where('is_dp', false)->whereIn('type', ['faktur_jual', 'faktur_beli'])->where('status', '!=', 'batal')->sum('dp_applied');

        return round($dp - $used, 2);
    }

    /** Faktur uang muka dari pesanan. */
    public static function downPayment(Document $order, float $amount): Document
    {
        $type = $order->type === 'pesanan_beli' ? 'faktur_beli' : 'faktur_jual';
        if (! in_array($order->type, ['pesanan_jual', 'pesanan_beli'], true) || $order->status !== 'terbuka') {
            throw new BizException('Uang muka hanya bisa dibuat dari pesanan yang berjalan.');
        }
        if ($amount <= 0 || $amount > round($order->total - $order->tax_total - $order->shipping, 2)) {
            throw new BizException('Nilai uang muka harus lebih dari nol dan tidak melebihi nilai pesanan.');
        }
        $tax = $order->lines()->whereNotNull('tax_id')->value('tax_id');

        return static::create($type, $order->only(['partner_id', 'branch_id', 'currency', 'rate', 'project_id', 'salesperson_id']) + ['is_dp' => true, 'source_id' => $order->id], [
            ['description' => 'Uang muka '.$order->number, 'qty' => 1, 'price' => $amount, 'tax_id' => $tax],
        ]);
    }

    /** Batalkan: jurnal dibalik, stok dikembalikan, dokumen asal dibuka lagi. */
    public static function cancel(Document $doc, ?string $why = null): Document
    {
        if ($doc->status === 'batal') {
            throw new BizException('Dokumen ini sudah batal.');
        }

        return DB::transaction(function () use ($doc, $why) {
            $doc = Document::lockForUpdate()->with('lines.product')->findOrFail($doc->id);
            if (Document::where('source_id', $doc->id)->where('status', '!=', 'batal')->exists()) {
                throw new BizException('Batalkan dulu dokumen lanjutannya.');
            }
            if (DB::table('payment_allocations as a')->join('payments as p', 'p.id', '=', 'a.payment_id')->where('a.document_id', $doc->id)->where('p.status', 'posted')->exists()) {
                throw new BizException('Batalkan dulu pembayaran untuk dokumen ini.');
            }
            if ($doc->is_dp && $doc->source && static::downPaymentBalance($doc->source) < ($doc->dpp ?: $doc->subtotal) - 0.01) {
                throw new BizException('Uang muka ini sudah dipakai di faktur lain. Batalkan faktur itu dulu.');
            }
            $posted = in_array($doc->status, ['terbuka', 'selesai'], true);
            if ($posted) {
                static::undoStock($doc);
                foreach (Journal::where('source_type', Document::class)->where('source_id', $doc->id)->where('type', '!=', 'balik')->where('status', 'posted')->with('lines')->get() as $journal) {
                    Ledger::reverse($journal, null, 'Pembatalan '.$doc->number);
                }
                RevenueService::uninvoice($doc);
                static::syncSource($doc, -1);
                $points = LoyaltyEntry::where('document_id', $doc->id)->sum('points');
                if ($points && $doc->partner) {
                    static::points($doc->partner, -$points, $doc, 'Batal '.$doc->number);
                }
            }
            $doc->approvals()->where('status', 'menunggu')->update(['status' => 'batal']);
            $doc->update(['status' => 'batal', 'meta' => array_merge($doc->meta ?? [], ['alasan_batal' => $why])]);
            static::refreshPaid($doc);
            AutomationService::fire($doc, 'dibatalkan');

            return $doc;
        });
    }

    /** Kembalikan stok persis seperti geraknya dulu; bila nilainya sudah berubah, selisihnya dibukukan. */
    protected static function undoStock(Document $doc): void
    {
        $gap = [];
        $moves = StockMove::with('product.category', 'lot')->where('source_type', Document::class)->where('source_id', $doc->id)->where('kind', '!=', 'batal')->orderByDesc('id')->get();
        foreach ($moves as $move) {
            $opt = ['date' => now(), 'source' => $doc, 'kind' => 'batal', 'description' => 'Batal '.$doc->number, 'lot_number' => $move->lot?->number, 'expired_at' => $move->lot?->expired_at];
            if ($move->qty < 0) {
                StockService::in($move->product, $move->warehouse_id, -$move->qty, (float) $move->unit_cost, $opt + ['value' => -$move->value, 'location_id' => $move->location_id]);

                continue;
            }
            $out = StockService::out($move->product, $move->warehouse_id, (float) $move->qty, $opt + ['unit_cost' => (float) $move->unit_cost, 'asal' => $doc]);
            $account = StockService::inventoryAccount($move->product);
            $gap[$account] = round(($gap[$account] ?? 0) + $move->value - $out, 2);
        }
        $lines = array_map(fn ($id, $v) => [$id, $v, 0], array_keys($gap), $gap);
        $lines[] = ['selisih_stok', 0, array_sum($gap)];
        // Tanpa sumber dokumen, supaya jurnal ini tidak ikut dibalik.
        Ledger::post(['date' => now(), 'type' => 'stok', 'description' => 'Selisih nilai stok batal '.$doc->number], $lines);
    }

    /** Terapkan promo aktif ke dokumen draf. */
    public static function applyPromo(Document $doc, string $channel = 'semua'): array
    {
        $lines = $doc->lines()->with('product')->get()->filter(fn ($l) => $l->product && ! str_starts_with((string) $l->description, '[Gratis]'));
        $promo = PriceService::promo($lines->map(fn ($l) => ['product' => $l->product, 'qty' => $l->qty, 'price' => $l->price * (1 - $l->discount / 100)])->all(), $channel, $doc->promo_code);
        $doc->lines()->where('description', 'like', '[Gratis]%')->delete();
        foreach ($promo['free'] as $free) {
            $product = Product::find($free['product_id']);
            $doc->lines()->create(['product_id' => $product->id, 'description' => '[Gratis] '.$product->name, 'qty' => $free['qty'], 'unit_id' => $product->unit_id, 'price' => 0, 'position' => 999]);
        }
        $doc->update(['discount_amount' => $promo['discount']]);
        Promotion::whereIn('id', $promo['ids'])->increment('used_count');
        static::recalc($doc);

        return $promo['names'];
    }
}
