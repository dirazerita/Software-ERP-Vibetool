<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\CashTransaction;
use App\Models\Document;
use App\Models\Journal;
use App\Models\Payment;
use App\Support\Once;
use App\Support\Rp;
use Illuminate\Support\Facades\DB;

/** Penerimaan, pembayaran, giro, dan kas. */
class PaymentService
{
    public const METHODS = ['tunai' => 'Tunai', 'transfer' => 'Transfer bank', 'qris' => 'QRIS', 'kartu' => 'Kartu', 'ewallet' => 'E-wallet', 'giro' => 'Giro/cek', 'gateway' => 'Payment gateway'];

    /** Buat pembayaran sekaligus alokasinya. $allocations: [document_id => jumlah]. */
    public static function create(array $attrs, array $allocations = [], bool $submit = true): Payment
    {
        return DB::transaction(function () use ($attrs, $allocations, $submit) {
            $attrs['amount'] ??= array_sum($allocations);
            $payment = Payment::create($attrs + ['date' => now(), 'status' => 'draft', 'user_id' => auth()->id()]);
            foreach ($allocations as $documentId => $amount) {
                $amount > 0 && $payment->allocations()->create(['document_id' => $documentId, 'amount' => $amount]);
            }

            return $submit ? static::submit($payment) : $payment;
        });
    }

    public static function submit(Payment $payment): Payment
    {
        if (! in_array($payment->status, ['draft', 'ditolak'], true)) {
            throw new BizException('Pembayaran ini sudah diproses.');
        }
        if (ApprovalService::request($payment, $payment->type === 'terima' ? 'penerimaan_kas' : 'pembayaran', $payment->amount * $payment->rate)) {
            $payment->update(['status' => 'menunggu']);

            return $payment;
        }

        return static::post($payment);
    }

    public static function post(Payment $payment): Payment
    {
        return DB::transaction(function () use ($payment) {
            $payment = Payment::lockForUpdate()->with('allocations.document')->findOrFail($payment->id);
            if (! in_array($payment->status, ['draft', 'menunggu', 'ditolak'], true)) {
                throw new BizException('Pembayaran ini sudah diproses.');
            }
            if ($payment->amount <= 0) {
                throw new BizException('Isi jumlah pembayaran.');
            }
            $allocated = $payment->allocations->sum('amount');
            if ($allocated > $payment->amount + 0.01) {
                throw new BizException('Alokasi melebihi jumlah pembayaran.');
            }
            $in = $payment->type === 'terima';
            $fx = 0.0;
            foreach ($payment->allocations as $a) {
                $doc = Document::lockForUpdate()->find($a->document_id);
                if (! $doc || $doc->type !== ($in ? 'faktur_jual' : 'faktur_beli') || $doc->partner_id !== $payment->partner_id) {
                    throw new BizException('Faktur yang dipilih tidak cocok dengan pembayaran ini.');
                }
                if ($doc->status !== 'terbuka') {
                    throw new BizException("{$doc->number} sudah lunas atau dibatalkan.");
                }
                if ($doc->currency !== ($payment->currency ?: 'IDR')) {
                    throw new BizException("{$doc->number} memakai {$doc->currency}. Samakan mata uang pembayarannya.");
                }
                if ($a->amount > $doc->total - $doc->paid + 0.01) {
                    throw new BizException("Alokasi ke {$doc->number} melebihi sisa ".Rp::f($doc->total - $doc->paid, $doc->currency).'.');
                }
                $fx += round($a->amount * ($doc->rate - $payment->rate), 2);
            }
            $r = $payment->rate;
            $gross = round($payment->amount * $r, 2);
            $withheld = round($payment->withholding * $r, 2);
            $charge = round($payment->charge * $r, 2);
            $giro = $payment->method === 'giro';
            $cash = $giro ? ($in ? 'giro_masuk' : 'giro_keluar') : ($payment->account_id ?: throw new BizException('Pilih akun kas atau bank.'));
            $lines = $in
                ? [
                    [$cash, $gross - $withheld - $charge, 0],
                    [$payment->withholding_account_id ?: 'pph_dimuka', $withheld, 0],
                    ['beban_admin_bank', $charge, 0],
                    ['piutang', 0, $gross + $fx],
                    ['laba_kurs', $fx, 0],
                ]
                : [
                    ['hutang', $gross + $fx, 0],
                    ['laba_kurs', 0, $fx],
                    ['beban_admin_bank', $charge, 0],
                    [$cash, 0, $gross - $withheld + $charge],
                    [$payment->withholding_account_id ?: 'hutang_pph', 0, $withheld],
                ];
            $journal = Ledger::post([
                'date' => $payment->date, 'type' => 'pembayaran', 'partner_id' => $payment->partner_id, 'branch_id' => $payment->branch_id,
                'description' => ($in ? 'Penerimaan ' : 'Pembayaran ').$payment->number.($payment->partner ? ' - '.$payment->partner->name : ''),
            ], $lines, $payment);
            $payment->update(['status' => 'posted', 'journal_id' => $journal?->id, 'giro_status' => $giro ? 'belum cair' : null]);
            foreach ($payment->allocations as $a) {
                DocumentService::refreshPaid($a->document->fresh());
            }
            TaxSlipService::fromPayment($payment);
            AutomationService::fire($payment, 'diposting');

            return $payment;
        });
    }

    /** Giro cair: pindahkan dari penampung giro ke bank. */
    public static function clearGiro(Payment $payment, int $accountId, mixed $date): void
    {
        Once::run($payment, function () use ($payment, $accountId, $date) {
            static::assertGiro($payment);
            $value = round($payment->amount * $payment->rate - $payment->withholding * $payment->rate + ($payment->type === 'terima' ? -1 : 1) * $payment->charge * $payment->rate, 2);
            DB::transaction(function () use ($payment, $accountId, $date, $value) {
                Ledger::post(
                    ['date' => $date, 'type' => 'pembayaran', 'partner_id' => $payment->partner_id, 'description' => 'Giro cair '.$payment->giro_number],
                    $payment->type === 'terima' ? [[$accountId, $value, 0], ['giro_masuk', 0, $value]] : [['giro_keluar', $value, 0], [$accountId, 0, $value]],
                    $payment,
                );
                $payment->update(['giro_status' => 'cair', 'account_id' => $accountId]);
            });
        });
    }

    /** Giro ditolak bank: tagihan kembali terbuka. */
    public static function bounceGiro(Payment $payment, mixed $date): void
    {
        Once::run($payment, function () use ($payment, $date) {
            static::assertGiro($payment);
            static::cancel($payment, $date, 'Giro ditolak '.$payment->giro_number);
            $payment->fresh()->update(['giro_status' => 'ditolak']);
        });
    }

    protected static function assertGiro(Payment $payment): void
    {
        if ($payment->method !== 'giro' || $payment->status !== 'posted' || $payment->giro_status !== 'belum cair') {
            throw new BizException('Giro ini sudah diproses.');
        }
    }

    public static function cancel(Payment $payment, mixed $date = null, ?string $why = null): void
    {
        Once::run($payment, function () use ($payment, $date, $why) {
            DB::transaction(function () use ($payment, $date, $why) {
                if ($payment->status === 'batal') {
                    throw new BizException('Pembayaran ini sudah batal.');
                }
                if ($payment->status === 'posted') {
                    foreach (Journal::where('source_type', Payment::class)->where('source_id', $payment->id)->where('type', '!=', 'balik')->where('status', 'posted')->with('lines')->get() as $journal) {
                        Ledger::reverse($journal, $date, $why ?? 'Pembatalan '.$payment->number);
                    }
                }
                $payment->update(['status' => 'batal']);
                TaxSlipService::drop($payment);
                foreach ($payment->allocations()->with('document')->get() as $a) {
                    DocumentService::refreshPaid($a->document);
                }
            });
        });
    }

    /** Bayar atau terima lunas satu faktur. */
    public static function settle(Document $doc, int $accountId, string $method = 'transfer', ?float $amount = null, array $attrs = []): Payment
    {
        $amount = min($amount ?? INF, $doc->total - $doc->paid);

        return static::create($attrs + [
            'type' => $doc->type === 'faktur_jual' ? 'terima' : 'bayar', 'partner_id' => $doc->partner_id, 'account_id' => $accountId, 'method' => $method,
            'currency' => $doc->currency, 'rate' => $doc->currency === 'IDR' ? 1 : PriceService::rate($doc->currency), 'amount' => $amount, 'branch_id' => $doc->branch_id,
        ], [$doc->id => $amount]);
    }

    /** Kas masuk, kas keluar, dan transfer antar akun. */
    public static function postCash(CashTransaction $tx): void
    {
        Once::run($tx, function () use ($tx) {
            if ($tx->status !== 'draft') {
                throw new BizException('Transaksi kas ini sudah diproses.');
            }
            DB::transaction(function () use ($tx) {
                if ($tx->type === 'transfer') {
                    if (! $tx->to_account_id || $tx->to_account_id === $tx->account_id) {
                        throw new BizException('Pilih akun tujuan yang berbeda.');
                    }
                    $lines = [[$tx->to_account_id, $tx->amount, 0], [$tx->account_id, 0, $tx->amount]];
                } else {
                    $rows = $tx->lines()->get();
                    if ($rows->isEmpty()) {
                        throw new BizException('Isi rincian akunnya.');
                    }
                    $total = $rows->sum('amount');
                    $in = $tx->type === 'masuk';
                    $lines = [[$tx->account_id, $in ? $total : 0, $in ? 0 : $total]];
                    foreach ($rows as $row) {
                        $lines[] = [$row->account_id, $in ? 0 : $row->amount, $in ? $row->amount : 0, ['description' => $row->description, 'cost_center_id' => $row->cost_center_id, 'project_id' => $row->project_id]];
                    }
                    $tx->amount = $total;
                }
                $journal = Ledger::post(['date' => $tx->date, 'type' => 'kas', 'description' => $tx->description ?: $tx->number, 'partner_id' => $tx->partner_id, 'branch_id' => $tx->branch_id], $lines, $tx);
                $tx->update(['status' => 'posted', 'journal_id' => $journal?->id]);
            });
        });
    }

    public static function cancelCash(CashTransaction $tx): void
    {
        Once::run($tx, function () use ($tx) {
            if ($tx->status !== 'posted') {
                throw new BizException('Hanya transaksi yang sudah diposting yang bisa dibatalkan.');
            }
            Ledger::reverse($tx->journal, null, 'Pembatalan '.$tx->number);
            $tx->update(['status' => 'batal']);
        });
    }
}
