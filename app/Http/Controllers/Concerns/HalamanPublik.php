<?php

namespace App\Http\Controllers\Concerns;

use App\Exceptions\BizException;
use App\Models\BaseModel;
use App\Models\Company;
use App\Support\Tenant;
use Closure;
use Symfony\Component\HttpFoundation\Response;

/** Pembuka data untuk halaman tanpa login: lewat token acak atau alamat perusahaan. */
trait HalamanPublik
{
    protected function byToken(string $class, string $token, string $column = 'token'): BaseModel
    {
        abort_if(strlen($token) < 20, 404);
        $record = $class::withoutGlobalScopes()->where($column, $token)->firstOrFail();
        abort_unless($record->company?->is_active, 404);
        Tenant::set($record->company);

        return $record;
    }

    protected function company(string $slug): Company
    {
        $c = Company::where('slug', $slug)->where('is_active', true)->firstOrFail();
        Tenant::set($c);

        return $c;
    }

    /** Aturan bisnis yang dilanggar tampil sebagai pesan di halaman yang sama. */
    protected function attempt(Closure $do, string $ok)
    {
        try {
            $result = $do();
        } catch (BizException $e) {
            return back()->withInput()->with('galat', $e->getMessage());
        }

        return $result instanceof Response ? $result : back()->with('ok', $ok);
    }
}
