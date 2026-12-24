<?php

namespace App\Http\Middleware;

use App\Support\Kamus;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/** Memilih bahasa (akun, lalu kuki, lalu permintaan aplikasi) dan menerjemahkan halaman yang dikirim. */
class Bahasa
{
    /** Kunci JSON yang berisi teks untuk dibaca. API umum hanya pesannya, sebab nilai seperti status dipakai program lain. */
    protected const KEYS = ['pesan', 'message'];

    protected const PHONE_KEYS = [...self::KEYS, 'label', 'nilai', 'status', 'isi', 'shift'];

    public function handle(Request $request, Closure $next): Response
    {
        $api = $request->is('api/*');
        $code = $api ? substr((string) $request->header('Accept-Language'), 0, 2) : ($request->user()?->locale ?: $request->cookie('bahasa'));
        $code === 'zh' && $code = 'zh_CN';
        App::setLocale(Kamus::known($code) ? $code : 'id');

        $response = $next($request);
        if (! Kamus::active()) {
            return $response;
        }
        $type = (string) $response->headers->get('Content-Type');
        if ($response instanceof JsonResponse || str_contains($type, 'application/json')) {
            $data = json_decode((string) $response->getContent());
            if (isset($data->components)) {
                static::livewire($data->components);
            } elseif ($api && $data) {
                static::json($data, $request->is('api/v1/ponsel/*') ? self::PHONE_KEYS : self::KEYS);
            } else {
                return $response;
            }
            $response->setContent(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
        } elseif (str_contains($type, 'text/html') && is_string($response->getContent())) {
            $lang = str_replace('_', '-', preg_replace('/^k\d+_/', '', app()->getLocale()));
            $response->setContent(preg_replace('/(<html\b[^>]*\slang=")[^"]*"/', '${1}'.$lang.'"', Kamus::html($response->getContent()), 1));
        }

        return $response;
    }

    /** Hanya HTML-nya yang diterjemahkan. Potret komponen dibiarkan karena Livewire memeriksa keasliannya. */
    protected static function livewire(array $components): void
    {
        foreach ($components as $c) {
            if (is_string($c->effects->html ?? null)) {
                $c->effects->html = Kamus::html($c->effects->html);
            }
            foreach (['partials', 'islandFragments', 'slotFragments'] as $kind) {
                $parts = $c->effects->{$kind} ?? [];
                foreach ($parts as $k => $html) {
                    if (is_string($html)) {
                        is_array($parts) ? $c->effects->{$kind}[$k] = Kamus::html($html) : $c->effects->{$kind}->{$k} = Kamus::html($html);
                    }
                }
            }
        }
    }

    protected static function json(mixed $data, array $keys): void
    {
        foreach ($data as $k => $v) {
            if ($k === 'cara' && is_object($v) && in_array('label', $keys, true)) {
                // Nama cara bayar; di ringkasan shift isinya angka.
                foreach ($v as $code => $name) {
                    is_string($name) && $v->{$code} = Kamus::teks($name);
                }
            } elseif (is_object($v) || is_array($v)) {
                static::json($v, $keys);
            } elseif (is_object($data) && is_string($v) && in_array($k, $keys, true)) {
                $data->{$k} = Kamus::teks($v);
            }
        }
    }
}
