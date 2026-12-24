<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\User;
use App\Models\UserIdentity;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/** Masuk dengan akun kantor: OpenID Connect dengan alur kode dan PKCE, atau SAML lewat SamlService. */
class SsoService
{
    /** @return array<string, string> kunci => nama tombol */
    public static function buttons(): array
    {
        return array_map(fn ($p) => $p['label'], array_filter(config('sso'), fn ($p, $k) => $k === 'saml' ? SamlService::ready() : ! empty($p['id']) && ! empty($p['secret']) && ! empty($p['issuer']), ARRAY_FILTER_USE_BOTH));
    }

    protected static function provider(string $key): array
    {
        abort_unless(isset(static::buttons()[$key]), 404);

        return config('sso')[$key];
    }

    protected static function discover(array $p): array
    {
        return Cache::remember('sso:'.sha1($p['issuer']), 3600, function () use ($p) {
            $d = Http::timeout(config('erp.http_timeout'))->get(rtrim($p['issuer'], '/').'/.well-known/openid-configuration')->throw()->json();
            if (rtrim($d['issuer'] ?? '', '/') !== rtrim($p['issuer'], '/') || empty($d['authorization_endpoint']) || empty($d['token_endpoint'])) {
                throw new BizException('Alamat penyedia akun tidak cocok. Periksa pengaturan SSO.');
            }

            return $d;
        });
    }

    protected static function guard(callable $do): mixed
    {
        try {
            return $do();
        } catch (BizException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);
            throw new BizException('Penyedia akun sedang tidak bisa dihubungi. Coba lagi atau masuk dengan kata sandi.');
        }
    }

    public static function start(string $key): string
    {
        $p = static::provider($key);
        if ($key === 'saml') {
            return static::guard(fn () => SamlService::start());
        }
        $d = static::guard(fn () => static::discover($p));
        $flow = ['kunci' => $key, 'state' => Str::random(40), 'nonce' => Str::random(40), 'verifier' => Str::random(80)];
        session(['sso' => $flow]);

        return $d['authorization_endpoint'].(str_contains($d['authorization_endpoint'], '?') ? '&' : '?').http_build_query(array_filter([
            'client_id' => $p['id'], 'redirect_uri' => route('sso.kembali', $key), 'response_type' => 'code', 'scope' => 'openid email profile', 'state' => $flow['state'], 'nonce' => $flow['nonce'],
            'code_challenge' => static::b64(hash('sha256', $flow['verifier'], true)), 'code_challenge_method' => 'S256', 'hd' => $p['domain'] ?? null,
        ]));
    }

    public static function finish(string $key, ?string $code, ?string $state): User
    {
        $p = static::provider($key);
        $flow = session()->pull('sso');
        if (! $code || ! $state || ($flow['kunci'] ?? null) !== $key || ! hash_equals($flow['state'], $state)) {
            throw new BizException('Proses masuk terputus. Ulangi dari awal.');
        }
        if ($key === 'saml') {
            return static::user($key, SamlService::claims($code, $state), $p);
        }
        $claims = static::guard(function () use ($p, $key, $code, $flow) {
            $r = Http::asForm()->timeout(config('erp.http_timeout'))->post(static::discover($p)['token_endpoint'], ['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => route('sso.kembali', $key), 'client_id' => $p['id'], 'client_secret' => $p['secret'], 'code_verifier' => $flow['verifier']])->throw();

            return static::claims((string) $r->json('id_token'));
        });
        static::verify($claims, $p, $flow['nonce']);

        return static::user($key, $claims, $p);
    }

    /** Token diterima langsung dari penyedia lewat TLS, jadi isinya cukup diperiksa tanpa tanda tangan (OIDC Core 3.1.3.7 butir 6). */
    protected static function claims(string $jwt): array
    {
        $parts = explode('.', $jwt);

        return count($parts) === 3 ? (json_decode((string) base64_decode(strtr($parts[1], '-_', '+/')), true) ?: []) : [];
    }

    protected static function verify(array $c, array $p, string $nonce): void
    {
        $aud = (array) ($c['aud'] ?? []);
        $ok = rtrim((string) ($c['iss'] ?? ''), '/') === rtrim($p['issuer'], '/') && in_array($p['id'], $aud, true) && (count($aud) === 1 || ($c['azp'] ?? null) === $p['id'])
            && ($c['exp'] ?? 0) > time() - 60 && ($c['iat'] ?? 0) < time() + 300 && hash_equals($nonce, (string) ($c['nonce'] ?? '')) && ! empty($c['sub']);
        if (! $ok) {
            throw new BizException('Jawaban penyedia akun tidak sah. Ulangi dari awal.');
        }
        if (! empty($p['domain']) && ($c['hd'] ?? null) !== $p['domain']) {
            throw new BizException('Gunakan akun '.$p['domain'].'.');
        }
    }

    /** Hanya pengguna yang sudah ditambahkan pemilik yang bisa masuk; SSO tidak membuat akun baru. */
    protected static function user(string $key, array $c, array $p): User
    {
        $link = UserIdentity::where('provider', $key)->where('subject', $c['sub'])->first();
        $user = $link?->user;
        if (! $user) {
            $sure = ! empty($p['trust_email']) || filter_var($c['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $email = mb_strtolower((string) ($c['email'] ?? (! empty($p['trust_email']) ? ($c['preferred_username'] ?? '') : '')));
            if ($email === '' || ! $sure) {
                throw new BizException('Email di akun itu belum terverifikasi.');
            }
            $user = User::whereRaw('LOWER(email) = ?', [$email])->first() ?? throw new BizException("Email $email belum terdaftar di sini. Minta pemilik menambahkan Anda sebagai pengguna.");
            UserIdentity::create(['user_id' => $user->id, 'provider' => $key, 'subject' => $c['sub']]);
        }
        if (! $user->is_active) {
            throw new BizException('Akun Anda sedang dinonaktifkan.');
        }

        return $user;
    }

    protected static function b64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
