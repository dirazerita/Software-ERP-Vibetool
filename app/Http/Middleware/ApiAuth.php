<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;

/** Token API: menentukan perusahaan dan pengguna, lalu membatasi hak baca/tulis. */
class ApiAuth
{
    public function handle(Request $request, Closure $next)
    {
        $plain = (string) $request->bearerToken();
        $token = $plain !== '' ? ApiToken::withoutGlobalScopes()->with('user', 'company')->where('token', hash('sha256', $plain))->first() : null;
        if (! $token || ($token->expires_at && $token->expires_at->endOfDay()->isPast()) || ! $token->user?->is_active || ! $token->company || ! $token->user->canAccessTenant($token->company)) {
            return response()->json(['pesan' => 'Token tidak berlaku.'], 401);
        }
        if (! $request->isMethodSafe() && ! in_array('tulis', $token->abilities ?? [], true)) {
            return response()->json(['pesan' => 'Token ini hanya boleh membaca.'], 403);
        }
        Tenant::set($token->company);
        auth()->setUser($token->user);
        // Cukup dicatat per menit supaya setiap bacaan tidak ikut menulis ke basis data.
        (! $token->last_used_at || $token->last_used_at < now()->subMinute()) && ApiToken::withoutEvents(fn () => $token->update(['last_used_at' => now()]));

        return $next($request);
    }
}
