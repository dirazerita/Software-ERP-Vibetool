<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\AccessLog;
use App\Models\CustomsDocument;
use App\Models\CustomsLine;
use App\Models\Document;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\StockEntryLine;
use App\Models\StockMove;
use App\Support\Tenant;
use Illuminate\Support\Collection;

/** Pembukuan kawasan berikat (IT Inventory): dokumen pabean, posisi barang dalam proses, dan mutasi per golongan barang. */
class CustomsService
{
    public const TYPES = ['BC 2.0' => 'BC 2.0 Impor untuk dipakai', 'BC 2.3' => 'BC 2.3 Impor ke tempat penimbunan berikat', 'BC 2.5' => 'BC 2.5 Pengeluaran ke dalam negeri', 'BC 2.6.1' => 'BC 2.6.1 Keluar dengan jaminan', 'BC 2.6.2' => 'BC 2.6.2 Masuk kembali dengan jaminan', 'BC 2.7' => 'BC 2.7 Antar tempat penimbunan berikat', 'BC 3.0' => 'BC 3.0 Ekspor', 'BC 3.3' => 'BC 3.3 Ekspor dari pusat logistik berikat', 'BC 4.0' => 'BC 4.0 Masuk dari dalam negeri', 'BC 4.1' => 'BC 4.1 Keluar kembali ke dalam negeri', 'P3BET' => 'P3BET', 'PPFTZ-02' => 'PPFTZ-02'];

    public const CATEGORIES = ['bahan_baku' => 'Bahan baku', 'bahan_penolong' => 'Bahan penolong', 'hasil_produksi' => 'Hasil produksi', 'barang_modal' => 'Barang modal', 'litbang' => 'Barang penelitian dan pengembangan', 'bahan_bakar' => 'Bahan bakar', 'kantor' => 'Peralatan perkantoran', 'sisa' => 'Sisa dan barang rusak'];

    public static function types(): array
    {
        $extra = array_filter(array_map('trim', explode(',', (string) Tenant::setting('customs.types'))));

        return self::TYPES + array_combine($extra, $extra);
    }

    public static function category(Product $p): string
    {
        return $p->customs_category ?: ($p->is_manufactured ? 'hasil_produksi' : 'bahan_baku');
    }

    /** Lengkapi dari penerimaan atau surat jalan yang ditunjuk. */
    public static function complete(array $data): array
    {
        if ($doc = Document::find($data['document_id'] ?? null)) {
            $data['partner_id'] = ($data['partner_id'] ?? null) ?: $doc->partner_id;
            $data['proof_number'] = ($data['proof_number'] ?? null) ?: $doc->number;
            $data['proof_date'] = ($data['proof_date'] ?? null) ?: $doc->date->format('Y-m-d');
        }

        return $data;
    }

    public static function fill(CustomsDocument $c): void
    {
        if ($c->lines()->exists() || ! $c->document) {
            return;
        }
        foreach ($c->document->lines()->with('product')->get() as $l) {
            $l->product?->type === 'stok' && $c->lines()->create(['product_id' => $l->product_id, 'qty' => $l->qty * $l->factor, 'value' => $l->total, 'hs_code' => $l->product->hs_code]);
        }
    }

    public static function finish(CustomsDocument $c): void
    {
        if ($c->lines()->doesntExist()) {
            throw new BizException('Isi barangnya dulu.');
        }
        if (! $c->proof_number || ! $c->proof_date) {
            throw new BizException('Isi nomor dan tanggal bukti penerimaan atau pengeluaran barang.');
        }
        if (CustomsDocument::where('doc_type', $c->doc_type)->where('registration_number', $c->registration_number)->whereYear('registration_date', $c->registration_date->year)->where('status', 'selesai')->whereKeyNot($c->id)->exists()) {
            throw new BizException("{$c->doc_type} nomor {$c->registration_number} sudah ada.");
        }
        $c->update(['status' => 'selesai']);
    }

    /** Laporan pemasukan atau pengeluaran barang per dokumen pabean. */
    public static function byDocument(string $direction, string $from, string $to): Collection
    {
        return CustomsLine::with('customsDocument.partner', 'product.unit')->whereHas('customsDocument', fn ($q) => $q->where('direction', $direction)->where('status', 'selesai')->whereBetween('proof_date', [$from, $to]))->get()
            ->sortBy(fn ($l) => [$l->customsDocument->proof_date->format('Y-m-d'), $l->customs_document_id, $l->id])->values();
    }

    /** Penerimaan dan pengiriman yang belum punya dokumen pabean. */
    public static function missing(string $from, string $to): Collection
    {
        return Document::with('partner')->whereIn('type', ['penerimaan', 'pengiriman'])->whereIn('status', ['terbuka', 'selesai'])->whereBetween('date', [$from, $to])
            ->whereNotIn('id', CustomsDocument::whereNotNull('document_id')->select('document_id'))->orderBy('date')->limit(300)->get();
    }

    /** Posisi barang dalam proses. */
    public static function wip(string $at): array
    {
        $out = [];
        foreach (ProductionOrder::with('product.unit')->whereNotNull('started_at')->where('started_at', '<=', $at.' 23:59:59')->where(fn ($q) => $q->where('status', 'berjalan')->orWhere('finished_at', '>', $at.' 23:59:59'))->get() as $o) {
            $done = (float) StockMove::where('source_type', ProductionOrder::class)->where('source_id', $o->id)->where('product_id', $o->product_id)->where('qty', '>', 0)->where('date', '<=', $at)->sum('qty');
            $left = $o->qty - $done;
            if ($left > 0.0001 && $o->product) {
                $out[] = ['kode' => $o->product->sku, 'nama' => $o->product->name, 'satuan' => $o->product->unit?->name, 'jumlah' => $left, 'perintah' => $o->number];
            }
        }

        return $out;
    }

    /** Pertanggungjawaban mutasi: saldo awal, masuk, keluar, penyesuaian, saldo akhir, hasil opname, selisih. */
    public static function mutation(string $category, string $from, string $to): array
    {
        $products = Product::with('unit')->where('type', 'stok')->orderBy('sku')->get()->filter(fn ($p) => static::category($p) === $category);
        if ($products->isEmpty()) {
            return [];
        }
        $ids = $products->pluck('id');
        $sum = fn ($q) => $q->groupBy('product_id')->selectRaw('product_id, SUM(qty) v')->pluck('v', 'product_id');
        $open = $sum(StockMove::whereIn('product_id', $ids)->where('date', '<', $from));
        $base = fn () => StockMove::whereIn('product_id', $ids)->whereBetween('date', [$from, $to]);
        // Pemindahan antar gudang bukan pemasukan atau pengeluaran.
        $in = $sum($base()->whereNotIn('kind', ['transfer', 'titip', 'opname', 'batal'])->where('qty', '>', 0));
        $out = $sum($base()->whereNotIn('kind', ['transfer', 'titip', 'opname', 'batal'])->where('qty', '<', 0));
        // Dokumen yang batal mengurangi sisi asalnya.
        $backIn = $sum($base()->where('kind', 'batal')->where('qty', '<', 0));
        $backOut = $sum($base()->where('kind', 'batal')->where('qty', '>', 0));
        $fix = $sum($base()->where('kind', 'opname'));
        $rows = [];
        foreach ($products as $p) {
            $a = (float) ($open[$p->id] ?? 0);
            $i = (float) ($in[$p->id] ?? 0) + (float) ($backIn[$p->id] ?? 0);
            $o = -(float) ($out[$p->id] ?? 0) - (float) ($backOut[$p->id] ?? 0);
            $f = (float) ($fix[$p->id] ?? 0);
            if (! $a && ! $i && ! $o && ! $f) {
                continue;
            }
            $count = StockEntryLine::where('product_id', $p->id)->whereHas('stockEntry', fn ($q) => $q->where('type', 'opname')->where('status', 'selesai')->whereBetween('date', [$from, $to]))->exists();
            $end = round($a + $i - $o + $f, 4);
            // Hasil hitung fisik adalah saldo buku sebelum disesuaikan ditambah penyesuaiannya.
            $rows[] = ['kode' => $p->sku, 'nama' => $p->name, 'satuan' => $p->unit?->name, 'awal' => $a, 'masuk' => $i, 'keluar' => $o, 'sesuai' => $f, 'akhir' => $end, 'opname' => $count ? $end : null, 'selisih' => $count ? $f : null,
                'ket' => ! $count ? 'Belum diopname' : (abs($f) < 0.0001 ? 'Sesuai' : ($f > 0 ? 'Lebih' : 'Kurang'))];
        }

        return $rows;
    }

    public static function log(string $page): void
    {
        $user = auth()->user();
        if ($user && ! AccessLog::where('user_id', $user->id)->where('page', $page)->where('at', '>=', now()->subMinutes(5))->exists()) {
            AccessLog::create(['user_id' => $user->id, 'page' => $page, 'ip' => request()->ip(), 'at' => now()]);
        }
    }
}
