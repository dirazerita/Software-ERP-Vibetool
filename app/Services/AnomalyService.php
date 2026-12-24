<?php

namespace App\Services;

use App\Models\Document;
use App\Models\DocumentLine;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Support\Rp;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;

/** Pemeriksa transaksi yang tidak wajar. Semua aturannya bisa dijelaskan, bukan kotak hitam. */
class AnomalyService
{
    public static function scan(int $days = 90): array
    {
        $since = now()->subDays($days)->format('Y-m-d');
        $found = [];
        $add = function (string $level, string $title, string $detail, ?Document $doc = null) use (&$found) {
            $found[] = ['tingkat' => $level, 'judul' => $title, 'rincian' => $detail, 'dokumen' => $doc];
        };

        // Faktur pemasok ganda: nomor referensi sama, atau nilai dan tanggal sama.
        $bills = Document::with('partner')->where('type', 'faktur_beli')->where('status', '!=', 'batal')->where('date', '>=', $since)->get();
        foreach ($bills->filter(fn ($b) => $b->reference)->groupBy(fn ($b) => $b->partner_id.'|'.strtolower($b->reference))->filter(fn ($g) => $g->count() > 1) as $g) {
            $add('tinggi', 'Kemungkinan faktur pemasok ganda', $g->first()->partner?->name.' nomor '.$g->first()->reference.' tercatat '.$g->count().' kali: '.$g->pluck('number')->implode(', '), $g->last());
        }
        foreach ($bills->groupBy(fn ($b) => $b->partner_id.'|'.$b->date->format('Ymd').'|'.$b->total)->filter(fn ($g) => $g->count() > 1 && $g->first()->total > 0) as $g) {
            if ($g->pluck('reference')->filter()->unique()->count() > 1) {
                continue;
            }
            $add('sedang', 'Dua faktur beli dengan nilai sama di hari yang sama', $g->pluck('number')->implode(', ').' senilai '.Rp::f($g->first()->total), $g->last());
        }

        // Harga beli melonjak dari rata-rata.
        $lines = DocumentLine::with('document.partner', 'product')->whereNotNull('product_id')->where('price', '>', 0)
            ->whereHas('document', fn ($q) => $q->whereIn('type', ['pesanan_beli', 'faktur_beli'])->whereIn('status', ['terbuka', 'selesai'])->where('date', '>=', now()->subYear()->format('Y-m-d')))->get();
        foreach ($lines->groupBy('product_id') as $g) {
            $sorted = $g->sortBy(fn ($l) => $l->document->date)->values();
            if ($sorted->count() < 3) {
                continue;
            }
            $last = $sorted->last();
            $avg = $sorted->slice(0, -1)->avg(fn ($l) => $l->price / $l->factor);
            $now = $last->price / $last->factor;
            if ($avg > 0 && $now > $avg * 1.25 && $last->document->date->format('Y-m-d') >= $since) {
                $add('sedang', 'Harga beli naik tajam', $last->product->name.' dari rata-rata '.Rp::f($avg).' menjadi '.Rp::f($now).' ('.round(($now / $avg - 1) * 100).'%)', $last->document);
            }
        }

        // Jual rugi.
        $cost = DocumentLine::with('document', 'product')->whereNotNull('product_id')->where('cost_total', '>', 0)
            ->whereHas('document', fn ($q) => $q->where('type', 'faktur_jual')->whereIn('status', ['terbuka', 'selesai'])->where('date', '>=', $since))->get();
        foreach ($cost as $l) {
            if ($l->total * $l->document->rate < $l->cost_total) {
                $add('sedang', 'Dijual di bawah modal', $l->product->name.': jual '.Rp::f($l->total * $l->document->rate).', modal '.Rp::f($l->cost_total), $l->document);
            }
        }

        // Diskon besar, pembayaran bulat besar tanpa faktur, dokumen dibatalkan berulang.
        foreach (Document::where('type', 'faktur_jual')->whereIn('status', ['terbuka', 'selesai'])->where('date', '>=', $since)->where('subtotal', '>', 0)->whereRaw('discount_total > subtotal * 0.3')->get() as $d) {
            $add('sedang', 'Diskon lebih dari 30%', $d->number.' diskon '.Rp::f($d->discount_total).' dari '.Rp::f($d->subtotal), $d);
        }
        foreach (Payment::with('partner')->where('type', 'bayar')->where('status', 'posted')->where('date', '>=', $since)->where('amount', '>=', 5_000_000)->whereDoesntHave('allocations')->get() as $p) {
            $add('tinggi', 'Pembayaran tanpa faktur', $p->number.' ke '.($p->partner?->name ?? 'tanpa pemasok').' '.Rp::f($p->amount));
        }
        $cancel = DB::table('audit_logs')->where('company_id', Tenant::id())->where('auditable_type', Document::class)->where('event', 'diubah')->where('created_at', '>=', now()->subDays(30))
            ->where('changes', 'like', '%"batal"]%')->whereNotNull('user_id')->groupBy('user_id')->selectRaw('user_id, COUNT(*) c')->having(DB::raw('COUNT(*)'), '>=', 5)->get();
        foreach ($cancel as $row) {
            $add('sedang', 'Banyak pembatalan', User::find($row->user_id)?->name.' membatalkan '.$row->c.' dokumen dalam 30 hari terakhir.');
        }
        foreach (Product::where('type', 'stok')->where('qty_on_hand', '<', 0)->get() as $p) {
            $add('tinggi', 'Stok minus', $p->name.' tercatat '.Rp::n($p->qty_on_hand, 2));
        }
        usort($found, fn ($a, $b) => ['tinggi' => 0, 'sedang' => 1, 'rendah' => 2][$a['tingkat']] <=> ['tinggi' => 0, 'sedang' => 1, 'rendah' => 2][$b['tingkat']]);

        return $found;
    }
}
