<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\Payment;
use App\Models\TaxSlip;

/** Bukti potong PPh. Dibuat otomatis dari pembayaran yang dipotong, lalu dilengkapi dan diekspor ke Coretax. */
class TaxSlipService
{
    public const PATTERN = '/^\d{2}-\d{3}-\d{2}$/';

    /** @return array<string, string> untuk daftar saran di isian */
    public static function codes(): array
    {
        return array_map(fn ($c) => $c[0].' '.str_replace('.', ',', (string) $c[1]).'%', config('erp.pph'));
    }

    public static function fromPayment(Payment $payment): void
    {
        $amount = round($payment->withholding * $payment->rate, 2);
        if ($amount <= 0) {
            return;
        }
        $in = $payment->type === 'terima';
        $known = config('erp.pph')[$payment->tax_object_code] ?? null;
        $bill = $payment->allocations->first()?->document;
        $base = round($payment->allocations->sum(fn ($a) => $a->document && $a->document->total > 0 ? $a->amount / $a->document->total * ($a->document->total - $a->document->tax_total) * $a->document->rate : 0), 2);
        $deemed = $known[2] ?? 100;
        $rate = $known[1] ?? ($base > 0 ? round($amount / $base * 100, 2) : 0);
        TaxSlip::create([
            'kind' => $in ? 'diterima' : (str_starts_with((string) $payment->tax_object_code, '21-') ? 'pph21' : 'unifikasi'), 'date' => $payment->date, 'partner_id' => $payment->partner_id, 'payment_id' => $payment->id,
            'object_code' => $payment->tax_object_code, 'base' => $known && $rate > 0 ? round($amount / $rate / $deemed * 10000, 2) : $base, 'deemed' => $deemed, 'rate' => $rate, 'amount' => $amount,
            'document_kind' => $bill?->tax_number ? 'TaxInvoice' : 'CommercialInvoice', 'document_number' => $bill?->tax_number ?: ($bill?->reference ?: ($bill?->number ?? $payment->number)), 'document_date' => $bill?->date ?? $payment->date,
        ]);
    }

    /** Pembayaran dibatalkan: yang belum dilaporkan dihapus, yang sudah dilaporkan ditandai supaya dibatalkan juga di Coretax. */
    public static function drop(Payment $payment): void
    {
        foreach (TaxSlip::where('payment_id', $payment->id)->get() as $slip) {
            $slip->status === 'belum' ? $slip->delete() : $slip->update(['status' => 'batal']);
        }
    }

    public static function export(iterable $slips, string $kind): string
    {
        $slips = collect($slips)->where('kind', $kind)->where('status', '!=', 'batal')->values();
        if ($slips->isEmpty()) {
            throw new BizException('Tidak ada bukti potong jenis ini di pilihan Anda.');
        }
        $slips->each->loadMissing('partner');
        $xml = CoretaxService::slips($slips, $kind);
        $slips->each->update(['status' => 'diekspor']);

        return $xml;
    }
}
