<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\BankLink;
use App\Models\BankStatement;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Mutasi rekening otomatis lewat Moota (BCA, Mandiri, BRI, BNI, BSI, dan lainnya). */
class BankFeedService
{
    protected const BASE = 'https://app.moota.co/api/v2/';

    public static function ready(): bool
    {
        return filled(Tenant::setting('bank.moota.token'));
    }

    protected static function get(string $path, array $query = []): array
    {
        if (! static::ready()) {
            throw new BizException('Isi dulu token Moota di Pengaturan > Perusahaan > Integrasi.');
        }
        try {
            $r = Http::withToken(trim(Tenant::setting('bank.moota.token')))->acceptJson()->timeout(config('erp.http_timeout'))->get(self::BASE.$path, $query);
        } catch (Throwable) {
            throw new BizException('Moota tidak bisa dihubungi. Coba lagi nanti.');
        }
        if ($r->failed()) {
            throw new BizException($r->status() === 401 ? 'Token Moota ditolak. Periksa lagi di Pengaturan.' : 'Moota menolak permintaan: '.mb_substr((string) ($r->json('message') ?? $r->status()), 0, 200));
        }

        return $r->json() ?? [];
    }

    /** @return array<string, string> id rekening => nama */
    public static function banks(): array
    {
        $out = [];
        foreach (static::get('bank', ['per_page' => 100])['data'] ?? [] as $b) {
            $out[(string) ($b['bank_id'] ?? $b['token'] ?? '')] = trim(($b['label'] ?? $b['bank_type'] ?? 'Bank').' '.($b['account_number'] ?? '').' '.($b['atas_nama'] ?? ''));
        }

        return array_filter($out, fn ($v, $k) => $k !== '', ARRAY_FILTER_USE_BOTH);
    }

    /** Tarik mutasi. Kiriman ganda dikenali dari nomor mutasinya. */
    public static function pull(BankLink $link, ?Carbon $from = null): array
    {
        $from ??= ($link->synced_at ?? now()->subDays(30))->copy()->subDays(2);
        $new = $page = 0;
        do {
            $r = static::get('mutation', ['bank' => $link->external_id, 'start_date' => $from->format('Y-m-d'), 'end_date' => now()->format('Y-m-d'), 'per_page' => 100, 'page' => ++$page]);
            foreach ($r['data'] ?? [] as $row) {
                $new += static::store($link, $row) ? 1 : 0;
            }
        } while ($page < (int) ($r['last_page'] ?? 1) && $page < 200);
        $link->update(['synced_at' => now()]);

        return ['baru' => $new, 'cocok' => AccountingService::autoMatch((int) $link->account_id)];
    }

    protected static function store(BankLink $link, array $m): bool
    {
        $id = (string) ($m['mutation_id'] ?? $m['token'] ?? '');
        $amount = (float) ($m['amount'] ?? 0);
        if ($id === '' || $amount == 0 || empty($m['date'])) {
            return false;
        }

        return BankStatement::firstOrCreate(['hash' => hash('sha256', 'moota|'.$id)], [
            'account_id' => $link->account_id, 'date' => Carbon::parse($m['date'])->format('Y-m-d'), 'description' => trim((string) ($m['description'] ?? '')), 'reference' => $id,
            'amount' => strtoupper((string) ($m['type'] ?? 'CR')) === 'DB' ? -abs($amount) : abs($amount), 'balance' => isset($m['balance']) ? (float) $m['balance'] : null,
        ])->wasRecentlyCreated;
    }

    /** Kiriman langsung dari Moota. Tanda tangannya dihitung dari isi mentah. */
    public static function notify(Request $request): bool
    {
        $secret = (string) Tenant::setting('bank.moota.secret');
        if ($secret === '' || ! hash_equals(hash_hmac('sha256', $request->getContent(), $secret), (string) $request->header('Signature'))) {
            return false;
        }
        $links = BankLink::all()->keyBy('external_id');
        $touched = [];
        foreach ((array) $request->json()->all() as $m) {
            $link = is_array($m) ? $links->get((string) ($m['bank_id'] ?? '')) : null;
            $link && static::store($link, $m) && $touched[$link->account_id] = true;
        }
        array_map(fn ($id) => AccountingService::autoMatch((int) $id), array_keys($touched));

        return true;
    }

    public static function all(): int
    {
        return static::ready() ? BankLink::whereNotNull('account_id')->get()->sum(fn ($l) => static::pull($l)['baru']) : 0;
    }
}
