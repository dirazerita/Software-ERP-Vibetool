<?php

namespace App\Services;

use App\Models\Sequence;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class Numbering
{
    /** Nomor berikutnya. Pola: {YYYY} {YY} {MM} {####}. Penghitung dikunci agar tidak kembar. */
    public static function next(string $key, mixed $date = null, ?int $companyId = null): string
    {
        $companyId ??= Tenant::id();
        $date = $date ? Carbon::parse($date) : now();
        $format = Tenant::setting("numbering.$key") ?: (config('erp.numbering')[$key]['format'] ?? strtoupper(substr($key, 0, 3)).'/{YYYY}/{MM}/{####}');
        $period = str_contains($format, '{MM}') ? $date->format('Ym') : (str_contains($format, '{YY') ? $date->format('Y') : '-');

        $last = DB::transaction(function () use ($key, $period, $companyId) {
            $where = ['company_id' => $companyId, 'key' => $key, 'period' => $period];
            Sequence::withoutGlobalScopes()->insertOrIgnore($where + ['last' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $row = Sequence::withoutGlobalScopes()->where($where)->lockForUpdate()->first();
            $row->last++;
            $row->saveQuietly();

            return $row->last;
        });

        $number = strtr($format, ['{YYYY}' => $date->format('Y'), '{YY}' => $date->format('y'), '{MM}' => $date->format('m')]);

        return preg_replace_callback('/\{(#+)\}/', fn ($m) => str_pad((string) $last, strlen($m[1]), '0', STR_PAD_LEFT), $number);
    }
}
