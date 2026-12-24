<?php

namespace App\Http\Middleware;

use App\Models\Company;
use App\Support\Tenant;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;

/** Menyamakan perusahaan aktif di panel dengan konteks data aplikasi. */
class SetTenant
{
    public function handle(Request $request, Closure $next)
    {
        $company = Filament::getTenant();
        Tenant::set($company instanceof Company ? $company : null);

        return $next($request);
    }
}
