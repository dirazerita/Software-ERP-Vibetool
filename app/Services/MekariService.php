<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\Contract;
use App\Models\Document;
use App\Models\SignRequest;
use App\Support\Pdf;
use App\Support\Tenant;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Penghubung resmi lewat API Mekari: e-Faktur (Klikpajak, mitra resmi DJP), tanda tangan
 * tersertifikasi PSrE, dan e-Meterai (Mekari Sign). Kuncinya milik perusahaan sendiri.
 */
class MekariService
{
    protected const SIGN = '/v2/esign-hmac/v1/documents';

    public static function ready(): bool
    {
        return filled(Tenant::setting('mekari.id')) && filled(Tenant::setting('mekari.secret'));
    }

    /** Tanda tangan HMAC sesuai dokumentasi Mekari. Alamatnya selalu tanpa parameter. */
    public static function sign(string $id, string $secret, string $method, string $path, string $date): string
    {
        $signature = base64_encode(hash_hmac('sha256', "date: $date\n$method $path HTTP/1.1", $secret, true));

        return 'hmac username="'.$id.'", algorithm="hmac-sha256", headers="date request-line", signature="'.$signature.'"';
    }

    protected static function call(string $method, string $path, ?array $body = null, ?string $key = null, bool $raw = false): mixed
    {
        if (! static::ready()) {
            throw new BizException('Isi dulu kunci Mekari di Pengaturan > Perusahaan > Integrasi.');
        }
        $json = $body === null ? '' : json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $date = gmdate('D, d M Y H:i:s').' GMT';
        $headers = ['Authorization' => static::sign(trim(Tenant::setting('mekari.id')), trim(Tenant::setting('mekari.secret')), $method, $path, $date), 'Date' => $date, 'Digest' => 'SHA-256='.base64_encode(hash('sha256', $json, true))]
            + ($key ? ['X-Idempotency-Key' => $key] : []);
        try {
            $http = Http::withHeaders($headers)->timeout(60);
            $raw || $http->acceptJson();
            $body !== null && $http->withBody($json, 'application/json');
            $r = $http->send($method, (Tenant::setting('mekari.live') ? 'https://api.mekari.com' : 'https://sandbox-api.mekari.com').$path);
        } catch (Throwable) {
            throw new BizException('Mekari tidak bisa dihubungi. Coba lagi nanti.');
        }
        if ($r->failed()) {
            throw new BizException($r->status() === 401 ? 'Kunci Mekari ditolak. Periksa lagi di Pengaturan.' : 'Mekari menolak: '.Str::limit(static::reason($r->json() ?? []) ?: (string) $r->status(), 300));
        }

        return $raw ? $r->body() : ($r->json() ?? []);
    }

    protected static function reason(array $j): string
    {
        $text = $j['message'] ?? $j['error_description'] ?? '';
        $more = array_filter(array_map(fn ($e) => is_array($e) ? implode(', ', array_filter($e, 'is_string')) : (is_string($e) ? $e : ''), (array) ($j['errors'] ?? $j['error'] ?? [])));

        return trim((is_string($text) ? $text : '').' '.implode('; ', $more));
    }

    protected static function tax(string $rest = ''): string
    {
        return '/v2/klikpajak/'.(Tenant::setting('mekari.efaktur') ?: 'v2').'/efaktur/out'.$rest;
    }

    /** Buat faktur pajak lalu minta persetujuan DJP. */
    public static function submitTax(Document $doc): string
    {
        if ($doc->type !== 'faktur_jual' || ! in_array($doc->status, ['terbuka', 'selesai'], true)) {
            throw new BizException('Hanya faktur penjualan yang sudah diposting yang bisa dikirim.');
        }
        if ($doc->tax_external_id && ! in_array($doc->tax_status, ['batal', 'ditolak'], true)) {
            return static::refreshTax($doc);
        }
        $lines = CoretaxService::lines($doc);
        if (! $lines) {
            throw new BizException('Faktur ini tidak memakai PPN.');
        }
        $body = (Tenant::setting('mekari.efaktur') ?: 'v2') === 'v1' ? static::taxV1($doc, $lines) : static::taxV2($doc, $lines);
        $r = static::call('POST', static::tax(), $body, 'efaktur-'.$doc->id.'-'.($doc->tax_external_id ?: 0));
        $id = data_get($r, 'data.id') ?? throw new BizException('Klikpajak tidak memberi nomor. Coba lagi.');
        $doc->update(['tax_external_id' => (string) $id, 'tax_status' => 'draft']);
        static::readTax($doc, static::call('PUT', static::tax("/$id/approve")));

        return static::taxMessage($doc);
    }

    public static function refreshTax(Document $doc): string
    {
        static::readTax($doc, static::call('GET', static::tax('/'.rawurlencode($doc->tax_external_id))));

        return static::taxMessage($doc);
    }

    public static function cancelTax(Document $doc): string
    {
        static::readTax($doc, static::call('PUT', static::tax('/'.rawurlencode($doc->tax_external_id).'/cancel')));

        return static::taxMessage($doc);
    }

    protected static function readTax(Document $doc, array $r): void
    {
        $d = (array) ($r['data'] ?? []);
        $approval = strtoupper((string) ($d['approval_status'] ?? ''));
        $status = match (true) {
            str_starts_with(strtoupper((string) ($d['invoice_status'] ?? '')), 'CANCEL') => 'batal',
            $approval === 'APPROVED' => 'disetujui',
            str_contains($approval, 'REJECT') || str_contains($approval, 'FAIL') => 'ditolak',
            $approval === 'DRAFT' || $approval === '' => $doc->tax_status ?: 'draft',
            default => 'diproses',
        };
        $doc->update(['tax_status' => $status] + (! empty($d['document_number'] ?? $d['tax_invoice_number'] ?? null) ? ['tax_number' => $d['document_number'] ?? $d['tax_invoice_number']] : []));
    }

    protected static function taxMessage(Document $doc): string
    {
        return ['disetujui' => 'Disetujui DJP. Nomor faktur pajak '.$doc->tax_number.'.', 'ditolak' => 'Ditolak DJP. Periksa datanya lalu kirim ulang.', 'batal' => 'Faktur pajak dibatalkan.'][$doc->tax_status] ?? 'Sedang diproses DJP. Statusnya diperiksa lagi otomatis.';
    }

    protected static function sum(array $lines, string $key): float
    {
        return round(array_sum(array_column($lines, $key)), 2);
    }

    protected static function taxV1(Document $doc, array $lines): array
    {
        $p = $doc->partner;

        return [
            'client_reference_id' => $doc->number, 'transaction_detail' => CoretaxService::trx($doc), 'additional_trx_detail' => '00', 'substitution_flag' => false, 'substituted_faktur_id' => null, 'document_number' => null,
            'document_date' => $doc->date->format('Y-m-d'), 'reference' => $doc->number, 'total_dpp' => static::sum($lines, 'dpp'), 'total_ppn' => static::sum($lines, 'ppn'), 'total_ppnbm' => 0,
            'total_price' => round(array_sum(array_map(fn ($l) => $l['harga'] * $l['qty'], $lines)), 2), 'total_discount' => static::sum($lines, 'diskon'), 'downpayment_flag' => $doc->is_dp ? 1 : 0, 'downpayment_dpp' => 0, 'downpayment_ppn' => 0, 'downpayment_ppnbm' => 0,
            'customer' => ['name' => $p->name, 'npwp' => preg_replace('/\D/', '', (string) $p->npwp), 'nik' => preg_replace('/\D/', '', (string) $p->nik), 'address' => trim($p->address.' '.$p->city) ?: '-', 'email' => $p->email],
            'items' => array_map(fn ($l) => ['name' => $l['nama'], 'unit_price' => $l['harga'], 'quantity' => $l['qty'], 'selling_price' => round($l['harga'] * $l['qty'], 2), 'discount' => $l['diskon'], 'ppnbm_rate' => 0, 'dpp' => $l['dpp'], 'ppn' => $l['ppn'], 'ppnbm' => 0], $lines),
        ];
    }

    protected static function taxV2(Document $doc, array $lines): array
    {
        $p = $doc->partner;
        $npwp = preg_replace('/\D/', '', (string) $p->npwp);
        $nik = preg_replace('/\D/', '', (string) $p->nik);
        $byTin = strlen($npwp) === 16;

        return [
            'client_reference_id' => $doc->number, 'reference' => $doc->number, 'transaction_detail' => CoretaxService::trx($doc), 'tax_invoice_number_term' => 'NORMAL', 'document_date' => $doc->date->format('Y-m-d'),
            'total_tax_base' => static::sum($lines, 'dpp'), 'total_other_tax_base' => static::sum($lines, 'dpp_lain'), 'total_vat' => static::sum($lines, 'ppn'), 'total_stlg' => 0,
            'customer' => ['name' => $p->name, 'npwp' => $byTin ? $npwp : '0000000000000000', 'id_type' => $byTin ? 'NPWP' : 'NIK', 'other_id' => $byTin ? null : $nik, 'country_code' => 'IDN', 'address' => trim($p->address.' '.$p->city) ?: '-', 'nitku' => $byTin ? $npwp.'000000' : '000000', 'email' => $p->email],
            'items' => array_map(fn ($l) => ['goods_service' => $l['jasa'] ? 'SERVICE' : 'GOODS', 'goods_service_code' => '000000', 'goods_service_name' => $l['nama'], 'unit_price' => $l['harga'], 'unit_measurement' => $l['satuan'], 'quantity' => $l['qty'], 'selling_price' => round($l['harga'] * $l['qty'], 2), 'discount' => $l['diskon'], 'tax_base' => $l['dpp'], 'other_tax_base' => $l['dpp_lain'], 'vat' => $l['ppn'], 'stlg_rate' => 0, 'stlg' => 0], $lines),
        ];
    }

    /** Kirim kontrak untuk ditandatangani dengan sertifikat PSrE, atau dibubuhi e-Meterai. */
    public static function send(Contract $k, array $data): SignRequest
    {
        $stamp = $data['cara'] === 'meterai';
        [$pdf, $page] = static::contractPdf($k);
        $box = fn (string $type, int $x) => ['type_of' => $type, 'page' => $page, 'position_x' => $x, 'position_y' => 620, 'element_width' => $type === 'meterai' ? 80 : 160, 'element_height' => 80, 'canvas_width' => 595, 'canvas_height' => 842];
        $req = SignRequest::create([
            'signable_type' => $k::class, 'signable_id' => $k->id, 'title' => $k->label(), 'token' => bin2hex(random_bytes(20)), 'method' => $data['cara'], 'content_hash' => PortalService::hash($k),
            'signer_name' => $stamp ? 'e-Meterai' : $data['nama'], 'signer_email' => $stamp ? null : $data['email'], 'phone' => $data['telepon'] ?? null, 'external_status' => 'dikirim',
        ]);
        $body = ['doc' => base64_encode($pdf), 'filename' => str_replace('/', '-', $k->number).'.pdf', 'callback_url' => route('webhook.mekari', $req->token)] + ($stamp
            ? ['annotations' => [$box('meterai', 260)]]
            : ['signing_order' => false, 'signers' => [array_filter(['name' => $data['nama'], 'email' => $data['email'], 'phone_number' => $data['telepon'] ?? null, 'order' => 1]) + ['annotations' => [$box('signature', 360)]]]]);
        try {
            $r = static::call('POST', self::SIGN.($stamp ? '/stamp' : '/request_psre_sign'), $body, 'ttd-'.$req->id);
        } catch (BizException $e) {
            $req->delete();
            throw $e;
        }
        $id = data_get($r, 'data.id') ?? data_get($r, 'data.document_id') ?? data_get($r, 'document_id');
        $req->update(['external_id' => (string) $id]);

        return $req;
    }

    /** Berkas terakhir yang sudah dibubuhi meterai atau tanda tangan dipakai lagi, supaya pengesahan sebelumnya tetap menempel. */
    protected static function contractPdf(Contract $k): array
    {
        $done = SignRequest::where('signable_type', $k::class)->where('signable_id', $k->id)->where('status', 'ditandatangani')->whereNotNull('file')->where('content_hash', PortalService::hash($k))->latest('id')->value('file');
        $path = $done ?: ($k->file && str_ends_with(strtolower($k->file), '.pdf') ? $k->file : null);
        if ($path && Storage::disk('local')->exists($path)) {
            $pdf = Storage::disk('local')->get($path);

            return [$pdf, max(1, preg_match_all('#/Type\s*/Page(?![s\w])#', $pdf))];
        }
        if (blank($k->terms)) {
            throw new BizException('Isi klausul kontrak atau unggah berkas PDF-nya dulu.');
        }
        $made = Pdf::make('cetak.kontrak', ['k' => $k->load('partner', 'employee'), 'lembarTtd' => true]);

        return [$made->output(), $made->pages()];
    }

    public static function refreshSign(SignRequest $r): void
    {
        if ($r->status !== 'menunggu' || ! $r->external_id) {
            return;
        }
        Tenant::run($r->company, function () use ($r) {
            $d = (array) (static::call('GET', self::SIGN.'/'.rawurlencode($r->external_id))['data'] ?? []);
            $d = (array) ($d['attributes'] ?? $d);
            $state = strtolower((string) ($r->method === 'meterai' ? ($d['stamping_status'] ?? '') : ($d['signing_status'] ?? '')));
            if (in_array($state, ['completed', 'success', 'stamped', 'signed'], true)) {
                $path = 'berkas/'.$r->company_id.'/ttd-'.$r->id.'-'.bin2hex(random_bytes(6)).'.pdf';
                $pdf = static::call('GET', self::SIGN.'/'.rawurlencode($r->external_id).'/download', null, null, true);
                if (! str_starts_with($pdf, '%PDF')) {
                    throw new BizException('Berkas dari Mekari belum siap. Coba lagi sebentar.');
                }
                Storage::disk('local')->put($path, $pdf);
                $r->update(['status' => 'ditandatangani', 'external_status' => $state, 'signed_at' => now(), 'file' => $path]);
                $r->method === 'psre' && $r->signable instanceof Contract && $r->signable->status === 'draft' && $r->signable->update(['status' => 'aktif']);
            } elseif (in_array($state, ['voided', 'declined', 'failed', 'expired', 'rejected'], true)) {
                $r->update(['status' => 'batal', 'external_status' => $state]);
            } else {
                $r->update(['external_status' => $state ?: $r->external_status]);
            }
        });
    }

    public static function void(SignRequest $r): void
    {
        $r->external_id && static::call('PUT', self::SIGN.'/'.rawurlencode($r->external_id).'/void', ['reason' => 'Dibatalkan']);
        $r->update(['status' => 'batal']);
    }

    /** Dipanggil berkala: status yang belum final dibaca ulang. */
    public static function poll(): int
    {
        if (! static::ready()) {
            return 0;
        }
        $n = 0;
        foreach (Document::whereNotNull('tax_external_id')->whereIn('tax_status', ['draft', 'diproses'])->limit(100)->get() as $doc) {
            rescue(fn () => static::refreshTax($doc), report: false);
            $n++;
        }
        foreach (SignRequest::where('status', 'menunggu')->whereNotNull('external_id')->limit(100)->get() as $r) {
            rescue(fn () => static::refreshSign($r), report: false);
            $n++;
        }

        return $n;
    }
}
