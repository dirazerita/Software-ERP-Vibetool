<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\Document;
use App\Models\Payment;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** Tautan bayar Midtrans Snap atau Xendit Invoice, dan pencatatan otomatis saat lunas. */
class GatewayService
{
    public const PROVIDERS = ['midtrans' => 'Midtrans', 'xendit' => 'Xendit'];

    public static function enabled(): bool
    {
        return (bool) Tenant::setting('gateway.provider') && (bool) Tenant::setting('gateway.key');
    }

    /** Alamat halaman bayar. Dipakai ulang selama nilainya sama dan belum kedaluwarsa. */
    public static function createLink(Document $doc): string
    {
        if (! static::enabled()) {
            throw new BizException('Payment gateway belum diatur di Pengaturan > Perusahaan > Integrasi.');
        }
        $left = (int) round($doc->total - $doc->paid);
        if ($doc->type !== 'faktur_jual' || $doc->status !== 'terbuka' || $left <= 0) {
            throw new BizException('Faktur ini tidak punya sisa tagihan.');
        }
        if ($doc->currency !== 'IDR') {
            throw new BizException('Payment gateway hanya untuk faktur rupiah.');
        }
        $old = $doc->meta['gateway'] ?? null;
        if ($old && $old['nilai'] === $left && $old['penyedia'] === Tenant::setting('gateway.provider') && $old['sampai'] > time()) {
            return $old['url'];
        }
        $ref = 'ERP-'.$doc->company_id.'-'.$doc->id.'-'.strtoupper(bin2hex(random_bytes(4)));
        $http = Http::timeout(config('erp.http_timeout'))->withBasicAuth(Tenant::setting('gateway.key'), '')->acceptJson();
        $partner = $doc->partner;
        if (Tenant::setting('gateway.provider') === 'midtrans') {
            $host = Tenant::setting('gateway.live', false) ? 'https://app.midtrans.com' : 'https://app.sandbox.midtrans.com';
            $r = $http->post($host.'/snap/v1/transactions', [
                'transaction_details' => ['order_id' => $ref, 'gross_amount' => $left],
                'customer_details' => array_filter(['first_name' => $partner?->name, 'email' => $partner?->email, 'phone' => $partner?->phone]),
                'callbacks' => ['finish' => route('dokumen.publik', $doc->token)],
            ]);
            $url = $r->json('redirect_url');
        } else {
            $r = $http->post('https://api.xendit.co/v2/invoices', array_filter([
                'external_id' => $ref, 'amount' => $left, 'description' => 'Pembayaran '.$doc->number, 'payer_email' => $partner?->email, 'currency' => 'IDR', 'invoice_duration' => 86400,
                'success_redirect_url' => route('dokumen.publik', $doc->token),
            ]));
            $url = $r->json('invoice_url');
        }
        if (! $r->successful() || ! is_string($url) || ! str_starts_with($url, 'https://')) {
            throw new BizException('Payment gateway menolak permintaan ('.$r->status().'). Periksa kunci dan mode sandbox/produksi.');
        }
        $doc->update(['meta' => array_merge($doc->meta ?? [], ['gateway' => ['ref' => $ref, 'url' => $url, 'nilai' => $left, 'penyedia' => Tenant::setting('gateway.provider'), 'sampai' => time() + 82800]])]);

        return $url;
    }

    /** Pemberitahuan dari gateway. Hanya diterima bila tanda tangannya cocok. */
    public static function notify(string $provider, Request $request): bool
    {
        if ($provider !== Tenant::setting('gateway.provider') || ! static::enabled()) {
            return false;
        }
        if ($provider === 'midtrans') {
            $sign = hash('sha512', $request->input('order_id').$request->input('status_code').$request->input('gross_amount').Tenant::setting('gateway.key'));
            if (! hash_equals($sign, (string) $request->input('signature_key'))) {
                return false;
            }
            $paid = $request->input('transaction_status') === 'settlement' || ($request->input('transaction_status') === 'capture' && $request->input('fraud_status', 'accept') === 'accept');
            $ref = (string) $request->input('order_id');
            $amount = (float) $request->input('gross_amount');
        } else {
            $token = (string) Tenant::setting('gateway.callback');
            if ($token === '' || ! hash_equals($token, (string) $request->header('x-callback-token'))) {
                return false;
            }
            $paid = in_array($request->input('status'), ['PAID', 'SETTLED'], true);
            $ref = (string) $request->input('external_id');
            $amount = (float) ($request->input('paid_amount') ?? $request->input('amount'));
        }
        $paid && static::settle($ref, $amount);

        return true;
    }

    protected static function settle(string $ref, float $amount): void
    {
        if (! preg_match('/^ERP-(\d+)-(\d+)-[A-F0-9]{8}$/', $ref, $m) || (int) $m[1] !== Tenant::id() || $amount <= 0) {
            return;
        }
        DB::transaction(function () use ($ref, $amount, $m) {
            // Kunci faktur supaya pemberitahuan ganda tidak tercatat dua kali.
            $doc = Document::where('type', 'faktur_jual')->lockForUpdate()->find((int) $m[2]);
            if (! $doc || Payment::where('gateway_ref', $ref)->exists()) {
                return;
            }
            $use = $doc->status === 'terbuka' ? min($amount, $doc->total - $doc->paid) : 0;
            $use = abs($use - $doc->total + $doc->paid) < 1 ? $doc->total - $doc->paid : $use;
            PaymentService::post(PaymentService::create([
                'type' => 'terima', 'partner_id' => $doc->partner_id, 'account_id' => Ledger::account('gateway')->id, 'method' => 'gateway', 'amount' => max($use, $amount), 'gateway_ref' => $ref, 'reference' => $ref, 'branch_id' => $doc->branch_id,
            ], $use > 0 ? [$doc->id => $use] : [], false));
        });
    }
}
