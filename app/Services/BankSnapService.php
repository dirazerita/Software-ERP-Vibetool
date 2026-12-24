<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\BankConnection;
use App\Models\BankStatement;
use App\Models\PaymentBatchItem;
use Carbon\Carbon;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Sambungan langsung ke API bank menurut standar SNAP (Bank Indonesia): saldo, mutasi, cek nama rekening, transfer, dan status.
 * Memerlukan perjanjian dan kunci dari bank. Kiriman yang jawabannya tidak pasti tidak pernah diulang; statusnya ditanyakan ke bank.
 */
class BankSnapService
{
    /** nama, kode bank, alamat uji coba, alamat token, awalan layanan, CHANNEL-ID, layanan yang alamatnya berbeda */
    public const BANKS = [
        'bca' => ['BCA', '014', 'https://sandbox.bca.co.id', '/openapi/v1.0/access-token/b2b', '/openapi/v1.0/', '95051', []],
        'bri' => ['BRI', '002', 'https://sandbox.partner.api.bri.co.id', '/snap/v1.0/access-token/b2b', '/snap/v1.0/', null, [
            'bank-statement' => '/snap/v2.0/bank-statement', 'account-inquiry-internal' => '/intrabank/snap/v2.0/account-inquiry-internal', 'transfer-intrabank' => '/intrabank/snap/v2.0/transfer-intrabank',
            'account-inquiry-external' => '/interbank/snap/v2.0/account-inquiry-external', 'transfer-interbank' => '/interbank/snap/v2.0/transfer-interbank', 'transfer-rtgs' => '/rtgs/snap/v2.0/transfer-rtgs', ]],
        'bni' => ['BNI', '009', 'https://sandbox.bni.co.id', '/snap/v1/access-token/b2b', '/snap-service/v1/', null, []],
        'mandiri' => ['Mandiri', '008', null, '/openapi/auth/v2.0/access-token/b2b', '/openapi/', null, []],
        'lain' => ['Bank lain (SNAP)', null, null, '/v1.0/access-token/b2b', '/v1.0/', null, []],
    ];

    protected const SERVICE = ['transfer-intrabank' => '17', 'transfer-interbank' => '18', 'transfer-rtgs' => '22', 'transfer-skn' => '23'];

    /** Kode bank tujuan (Bank Indonesia). */
    public const CODES = [
        '014' => 'BCA', '008' => 'Mandiri', '009' => 'BNI', '002' => 'BRI', '451' => 'BSI', '200' => 'BTN', '022' => 'CIMB Niaga', '013' => 'Permata', '011' => 'Danamon', '028' => 'OCBC', '019' => 'Panin', '016' => 'Maybank',
        '426' => 'Mega', '147' => 'Muamalat', '213' => 'SMBC Indonesia (BTPN, Jenius)', '110' => 'BJB', '111' => 'Bank DKI', '113' => 'Bank Jateng', '114' => 'Bank Jatim', '501' => 'BCA Digital (blu)', '535' => 'SeaBank', '542' => 'Bank Jago', '490' => 'Neo Commerce', '153' => 'Sinarmas', '441' => 'KB Bank (Bukopin)', '567' => 'Allo Bank',
    ];

    public static function names(): array
    {
        return array_map(fn ($b) => $b[0], self::BANKS);
    }

    /** Tebak kode bank dari nama yang ditulis bebas, misalnya "Bank BCA". */
    public static function code(?string $name): ?string
    {
        $name = strtoupper(preg_replace('/\b(PT|BANK|TBK)\b/i', '', (string) $name));
        $alias = ['SYARIAH INDONESIA' => '451', 'CENTRAL ASIA' => '014', 'RAKYAT INDONESIA' => '002', 'NEGARA INDONESIA' => '009', 'TABUNGAN NEGARA' => '200', 'JENIUS' => '213', 'BTPN' => '213', 'BLU' => '501', 'BUKOPIN' => '441'];
        foreach ($alias + array_flip(array_map(fn ($n) => strtoupper(str_replace('Bank ', '', preg_replace('/ \(.*/', '', $n))), self::CODES)) as $word => $code) {
            if (preg_match('/\b'.preg_quote($word, '/').'\b/', $name)) {
                return sprintf('%03d', $code);
            }
        }

        return null;
    }

    protected static function url(BankConnection $c, string $service): array
    {
        [$name, , $test, $token, $prefix, , $special] = self::BANKS[$c->bank] ?? self::BANKS['lain'];
        $base = rtrim((string) ($c->base_url ?: ($c->environment === 'uji' ? $test : '')), '/');
        if ($base === '' || ! str_starts_with($base, 'https://')) {
            throw new BizException("Isi dulu alamat API $name di Sambungan API bank. Alamatnya diberikan oleh bank dan harus memakai https.");
        }
        $path = ($c->options ?? [])[$service] ?? ($service === 'token' ? $token : ($special[$service] ?? $prefix.$service));

        return [$base, '/'.ltrim($path, '/')];
    }

    protected static function http(array $headers): PendingRequest
    {
        return Http::withHeaders($headers)->acceptJson()->timeout(max(30, (int) config('erp.http_timeout')))->withOptions(['allow_redirects' => false]);
    }

    protected static function time(): string
    {
        return now('Asia/Jakarta')->format('Y-m-d\TH:i:sP');
    }

    /** Token B2B, ditandatangani dengan kunci privat perusahaan (SHA256withRSA). */
    public static function token(BankConnection $c): string
    {
        $key = 'snap:'.$c->id.':'.substr(sha1((string) $c->updated_at?->timestamp.$c->client_id), 0, 12);
        if ($cached = Cache::get($key)) {
            return decrypt($cached);
        }
        if (blank($c->client_id) || blank($c->client_secret) || blank($c->private_key)) {
            throw new BizException('Client ID, client secret, dan kunci privat sambungan ini belum lengkap.');
        }
        $time = static::time();
        $pem = openssl_pkey_get_private(trim($c->private_key));
        if (! $pem || ! openssl_sign($c->client_id.'|'.$time, $sign, $pem, OPENSSL_ALGO_SHA256)) {
            throw new BizException('Kunci privat tidak bisa dibaca. Tempel seluruh isi berkas PEM, termasuk baris BEGIN dan END.');
        }
        [$base, $path] = static::url($c, 'token');
        try {
            $r = static::http(['X-TIMESTAMP' => $time, 'X-CLIENT-KEY' => $c->client_id, 'X-SIGNATURE' => base64_encode($sign)])->post($base.$path, ['grantType' => 'client_credentials']);
        } catch (Throwable) {
            throw new BizException('Bank tidak bisa dihubungi. Coba lagi nanti.');
        }
        $token = $r->json('accessToken');
        if ($r->failed() || ! is_string($token) || $token === '') {
            throw new BizException('Bank menolak kunci sambungan: '.static::why($r->json() ?? [], $r->status()));
        }
        Cache::put($key, encrypt($token), max(60, (int) $r->json('expiresIn', 900) - 60));

        return $token;
    }

    protected static function why(array $j, int $status): string
    {
        return mb_substr(trim(($j['responseMessage'] ?? 'kode '.$status).(isset($j['responseCode']) ? ' ('.$j['responseCode'].')' : '')), 0, 200);
    }

    /** Tanda tangan layanan: HMAC-SHA512 atas metode, alamat, token, sidik isi, dan waktu. */
    public static function sign(string $secret, string $method, string $path, string $token, string $body, string $time): string
    {
        return base64_encode(hash_hmac('sha512', implode(':', [$method, $path, $token, strtolower(hash('sha256', $body)), $time]), $secret, true));
    }

    /** @return array{0: int, 1: array} status HTTP dan isi jawaban; status 0 berarti jawabannya tidak sampai */
    protected static function call(BankConnection $c, string $service, array $data, ?string $external = null): array
    {
        $token = static::token($c);
        [$base, $path] = static::url($c, $service);
        $time = static::time();
        $body = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $channel = $c->channel_id ?: (self::BANKS[$c->bank][5] ?? null);
        $headers = array_filter([
            'Authorization' => 'Bearer '.$token, 'X-TIMESTAMP' => $time, 'X-SIGNATURE' => static::sign($c->client_secret, 'POST', $path, $token, $body, $time),
            'X-PARTNER-ID' => $c->partner_id, 'CHANNEL-ID' => $channel, 'X-EXTERNAL-ID' => $external ?? static::external(),
        ]);
        try {
            $r = static::http($headers)->withBody($body, 'application/json')->post($base.$path);
        } catch (Throwable) {
            return [0, []];
        }

        return [$r->status(), $r->json() ?? []];
    }

    /** Nomor unik per hari, hanya angka. */
    public static function external(): string
    {
        return now()->format('YmdHis').sprintf('%06d', random_int(0, 999999));
    }

    protected static function ask(BankConnection $c, string $service, array $data): array
    {
        [$status, $j] = static::call($c, $service, $data);
        if ($status === 0) {
            throw new BizException('Bank tidak menjawab. Coba lagi nanti.');
        }
        if ($status >= 300 || ! str_starts_with((string) ($j['responseCode'] ?? ''), '200')) {
            throw new BizException('Bank menolak permintaan: '.static::why($j, $status));
        }

        return $j;
    }

    public static function balance(BankConnection $c): float
    {
        $j = static::ask($c, 'balance-inquiry', ['partnerReferenceNo' => static::external(), 'accountNo' => $c->source_number]);
        $row = $j['accountInfos'][0] ?? $j['accountInfos'] ?? [];
        $value = (float) ($row['availableBalance']['value'] ?? $row['ledgerBalance']['value'] ?? $row['amount']['value'] ?? 0);
        $c->forceFill(['balance' => $value, 'balance_at' => now()])->save();

        return $value;
    }

    /** Tarik mutasi ke rekonsiliasi bank. */
    public static function pull(BankConnection $c, ?Carbon $from = null): array
    {
        $from ??= ($c->synced_at ?? now()->subDays(7))->copy()->subDay();
        $new = 0;
        $seen = [];
        // Bank umumnya membatasi satu permintaan sampai 31 hari.
        for ($a = $from->copy()->startOfDay(); $a <= now(); $a->addDays(30)) {
            $b = $a->copy()->addDays(29)->endOfDay()->min(now());
            $j = static::ask($c, 'bank-statement', ['partnerReferenceNo' => static::external(), 'accountNo' => $c->source_number, 'fromDateTime' => $a->copy()->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i:sP'), 'toDateTime' => $b->copy()->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i:sP')]);
            foreach ($j['detailData'] ?? [] as $m) {
                $amount = (float) ($m['amount']['value'] ?? $m['amount'][0]['amount']['value'] ?? 0);
                if ($amount == 0 || empty($m['transactionDate'])) {
                    continue;
                }
                $id = implode('|', [$c->id, $m['transactionDate'], strtoupper((string) ($m['type'] ?? '')), $amount, $m['transactionId'] ?? $m['referenceNo'] ?? '', $m['remark'] ?? '']);
                $id .= '|'.($seen[$id] = ($seen[$id] ?? -1) + 1);
                $new += BankStatement::firstOrCreate(['hash' => hash('sha256', 'snap|'.$id)], [
                    'account_id' => $c->account_id, 'date' => Carbon::parse($m['transactionDate'])->setTimezone('Asia/Jakarta')->format('Y-m-d'), 'description' => trim((string) ($m['remark'] ?? '')), 'reference' => (string) ($m['transactionId'] ?? $m['referenceNo'] ?? '') ?: null,
                    'amount' => strtoupper((string) ($m['type'] ?? 'CREDIT')) === 'DEBIT' ? -abs($amount) : abs($amount),
                ])->wasRecentlyCreated ? 1 : 0;
            }
        }
        $c->forceFill(['synced_at' => now()])->save();

        return ['baru' => $new, 'cocok' => AccountingService::autoMatch((int) $c->account_id)];
    }

    /** Nama pemilik rekening tujuan menurut bank. */
    public static function holder(BankConnection $c, string $code, string $number): string
    {
        $own = $code === (self::BANKS[$c->bank][1] ?? null);
        $j = static::ask($c, $own ? 'account-inquiry-internal' : 'account-inquiry-external', ['partnerReferenceNo' => static::external(), 'beneficiaryAccountNo' => $number] + ($own ? [] : ['beneficiaryBankCode' => $code]));

        return trim((string) ($j['beneficiaryAccountName'] ?? ''));
    }

    /** Jalur transfer menurut bank tujuan dan jumlahnya. */
    public static function route(BankConnection $c, PaymentBatchItem $i): string
    {
        return match (true) {
            $i->bank_code === (self::BANKS[$c->bank][1] ?? null) => 'transfer-intrabank',
            $i->amount <= (float) (($c->options ?? [])['batas-online'] ?? 250000000) => 'transfer-interbank',
            default => 'transfer-rtgs',
        };
    }

    /**
     * Kirim satu transfer. Nomor acuannya sudah tersimpan lebih dulu oleh pemanggil.
     *
     * @return array{status: string, pesan: ?string, acuan: ?string} status: berhasil, gagal, atau periksa
     */
    public static function transfer(BankConnection $c, PaymentBatchItem $i): array
    {
        $data = [
            'partnerReferenceNo' => $i->reference, 'amount' => ['value' => number_format($i->amount, 2, '.', ''), 'currency' => 'IDR'],
            'beneficiaryAccountNo' => $i->bank_number, 'sourceAccountNo' => $c->source_number, 'transactionDate' => static::time(), 'remark' => mb_substr((string) $i->remark, 0, 40),
        ];
        if ($i->method !== 'transfer-intrabank') {
            $data += ['beneficiaryAccountName' => $i->checked_name ?: $i->bank_holder, 'beneficiaryBankCode' => $i->bank_code, 'beneficiaryBankName' => self::CODES[$i->bank_code] ?? ''];
        }
        if ($i->method === 'transfer-rtgs') {
            $data += ['beneficiaryCustomerResidence' => '1', 'beneficiaryCustomerType' => $i->kind === 'gaji' || $i->kind === 'klaim' ? '1' : '2'];
        }
        if ($c->bank === 'bri') {
            $data += ['feeType' => 'OUR'];
        }
        try {
            [$status, $j] = static::call($c, $i->method, $data, $i->external_id);
        } catch (BizException $e) {
            // Belum sempat terkirim: token atau pengaturan bermasalah.
            return ['status' => 'gagal', 'pesan' => $e->getMessage(), 'acuan' => null];
        }

        return static::outcome($status, $j) + ['acuan' => $j['referenceNo'] ?? null];
    }

    protected static function outcome(int $status, array $j): array
    {
        $code = (string) ($j['responseCode'] ?? '');

        return match (true) {
            str_starts_with($code, '200') => ['status' => 'berhasil', 'pesan' => null],
            // 202, 5xx, 409, dan tanpa jawaban belum tentu gagal.
            $status === 0 || $status >= 500 || $code === '' || in_array(substr($code, 0, 3), ['202', '409'], true) || str_starts_with($code, '5') => ['status' => 'periksa', 'pesan' => 'Menunggu kepastian dari bank.'],
            default => ['status' => 'gagal', 'pesan' => static::why($j, $status)],
        };
    }

    /** Tanyakan nasib transfer yang belum pasti. */
    public static function status(BankConnection $c, PaymentBatchItem $i): array
    {
        [$http, $j] = static::call($c, 'transfer/status', ['originalPartnerReferenceNo' => $i->reference, 'originalExternalId' => $i->external_id, 'serviceCode' => self::SERVICE[$i->method] ?? '18', 'transactionDate' => $i->sent_at->copy()->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i:sP')] + ($i->bank_reference ? ['originalReferenceNo' => $i->bank_reference] : []));
        $last = (string) ($j['latestTransactionStatus'] ?? '');

        return match (true) {
            $last === '00' => ['status' => 'berhasil', 'pesan' => null],
            in_array($last, ['04', '05', '06'], true) => ['status' => 'gagal', 'pesan' => mb_substr((string) ($j['transactionStatusDesc'] ?? 'Ditolak bank.'), 0, 200)],
            // 404: bank tidak mengenal nomornya. Baru dianggap gagal setelah sehari supaya tidak terkirim dua kali.
            $http === 404 && $i->sent_at < now()->subDay() => ['status' => 'gagal', 'pesan' => 'Bank tidak menemukan transaksi ini. Cocokkan dengan mutasi rekening sebelum mengirim ulang.'],
            default => ['status' => 'periksa', 'pesan' => 'Menunggu kepastian dari bank.'],
        };
    }

    public static function all(): int
    {
        return BankConnection::where('is_active', true)->whereNotNull('client_id')->get()->sum(fn ($c) => static::pull($c)['baru']);
    }
}
