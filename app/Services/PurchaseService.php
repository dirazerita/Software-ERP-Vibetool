<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\Document;
use App\Models\DocumentLine;
use App\Models\Partner;
use App\Models\RfqBid;
use App\Models\VendorRating;
use App\Support\Once;
use Illuminate\Support\Facades\DB;

class PurchaseService
{
    /** Undang pemasok ke RFQ. Tiap pemasok mendapat tautan sendiri untuk mengisi harga. */
    public static function invite(Document $rfq, array $partnerIds): int
    {
        if ($rfq->type !== 'rfq' || $rfq->status !== 'terbuka') {
            throw new BizException('Posting dulu RFQ ini sebelum mengundang pemasok.');
        }
        $count = 0;
        foreach (Partner::whereIn('id', $partnerIds)->where('is_vendor', true)->get() as $partner) {
            if ($partner->is_blocked || RfqBid::where('document_id', $rfq->id)->where('partner_id', $partner->id)->exists()) {
                continue;
            }
            $bid = RfqBid::create(['document_id' => $rfq->id, 'partner_id' => $partner->id, 'token' => bin2hex(random_bytes(20))]);
            foreach ($rfq->lines as $line) {
                $bid->lines()->create(['document_line_id' => $line->id, 'price' => 0, 'qty' => $line->qty]);
            }
            $partner->email && AutomationService::queue('email', $partner->email, 'Permintaan penawaran '.$rfq->number, "Yth. {$partner->name},\n\nMohon isi penawaran harga untuk {$rfq->number} di tautan berikut:\n".route('vendor.penawaran', $bid->token)."\n\nTerima kasih,\n".$rfq->company->name, $rfq);
            $count++;
        }

        return $count;
    }

    /** Simpan penawaran pemasok. $prices: [document_line_id => harga]. */
    public static function submitBid(RfqBid $bid, array $prices, ?int $leadDays, ?string $notes): void
    {
        if ($bid->document->status !== 'terbuka' || $bid->status === 'dipilih') {
            throw new BizException('Permintaan penawaran ini sudah ditutup.');
        }
        DB::transaction(function () use ($bid, $prices, $leadDays, $notes) {
            $total = 0;
            foreach ($bid->lines()->with('documentLine')->get() as $line) {
                $price = max(0, (float) ($prices[$line->document_line_id] ?? 0));
                $line->update(['price' => $price]);
                $total += $price * $line->qty;
            }
            $bid->update(['status' => 'masuk', 'lead_days' => $leadDays, 'notes' => $notes, 'submitted_at' => now(), 'total' => $total]);
        });
    }

    /** Buat pesanan ke pemasok terpilih dengan harga penawarannya. */
    public static function award(RfqBid $bid): Document
    {
        return Once::run($bid, function () use ($bid) {
            if ($bid->status !== 'masuk') {
                throw new BizException('Pemasok ini belum mengirim penawaran.');
            }

            return DB::transaction(function () use ($bid) {
                $rfq = $bid->document;
                $lines = $bid->lines()->with('documentLine')->get()->where('price', '>', 0)->map(fn ($l) => $l->documentLine->only(['product_id', 'description', 'unit_id', 'factor']) + ['qty' => $l->qty, 'price' => $l->price, 'source_line_id' => $l->document_line_id])->values()->all();
                if (! $lines) {
                    throw new BizException('Penawaran ini tidak berisi harga.');
                }
                $po = DocumentService::create('pesanan_beli', ['partner_id' => $bid->partner_id, 'source_id' => $rfq->id, 'warehouse_id' => $rfq->warehouse_id, 'project_id' => $rfq->project_id, 'due_date' => $bid->lead_days ? now()->addDays($bid->lead_days) : null], $lines);
                RfqBid::where('document_id', $rfq->id)->whereKeyNot($bid->id)->where('status', '!=', 'ditolak')->update(['status' => 'ditolak']);
                $bid->update(['status' => 'dipilih']);
                $rfq->update(['status' => 'selesai']);

                return $po;
            });
        });
    }

    /** Nilai pemasok: penilaian manual digabung ketepatan kirim nyata. */
    public static function score(Partner $partner): array
    {
        $manual = VendorRating::where('partner_id', $partner->id)->get()->avg(fn ($r) => ($r->quality + $r->delivery + $r->price + $r->service) / 4);
        $receipts = Document::with('source')->where('type', 'penerimaan')->where('partner_id', $partner->id)->where('status', 'selesai')->whereNotNull('source_id')->get()->filter(fn ($d) => $d->source?->due_date);
        $onTime = $receipts->isEmpty() ? null : round($receipts->filter(fn ($d) => $d->date <= $d->source->due_date)->count() / $receipts->count() * 100, 1);
        $parts = array_filter([$manual, $onTime === null ? null : $onTime / 10], fn ($v) => $v !== null);

        return ['manual' => $manual ? round($manual, 1) : null, 'tepat_waktu' => $onTime, 'nilai' => $parts ? round(array_sum($parts) / count($parts), 1) : null];
    }

    /** Harga beli terakhir dan termurah satu produk per pemasok. */
    public static function priceHistory(int $productId): array
    {
        return DocumentLine::with('document.partner')->where('product_id', $productId)->whereHas('document', fn ($q) => $q->whereIn('type', ['pesanan_beli', 'faktur_beli'])->whereIn('status', ['terbuka', 'selesai']))->latest('id')->limit(100)->get()
            ->groupBy('document.partner_id')->map(fn ($g) => ['pemasok' => $g->first()->document->partner?->name, 'terakhir' => $g->first()->price / $g->first()->factor, 'termurah' => $g->min(fn ($l) => $l->price / $l->factor), 'tanggal' => $g->first()->document->date->format('d/m/Y')])->values()->all();
    }
}
