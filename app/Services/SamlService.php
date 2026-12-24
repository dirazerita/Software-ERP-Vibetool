<?php

namespace App\Services;

use App\Exceptions\BizException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use OneLogin\Saml2\AuthnRequest;
use OneLogin\Saml2\Constants;
use OneLogin\Saml2\IdPMetadataParser;
use OneLogin\Saml2\Response;
use OneLogin\Saml2\Settings;
use OneLogin\Saml2\Utils;
use OneLogin\Saml2\ValidationError;
use Throwable;

/** Masuk lewat SAML 2.0. Hanya jawaban yang ditandatangani penyedia dan menjawab permintaan kita yang diterima. */
class SamlService
{
    protected const EMAIL = ['email', 'mail', 'emailAddress', 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/emailaddress', 'urn:oid:0.9.2342.19200300.100.1.3'];

    public static function ready(): bool
    {
        $c = config('sso.saml');

        return ! empty($c['metadata']) || (! empty($c['entity']) && ! empty($c['url']) && ! empty($c['cert']));
    }

    protected static function idp(): array
    {
        $c = config('sso.saml');
        if (empty($c['metadata'])) {
            return ['entityId' => $c['entity'], 'singleSignOnService' => ['url' => $c['url'], 'binding' => Constants::BINDING_HTTP_REDIRECT], 'x509cert' => $c['cert']];
        }

        return Cache::remember('saml:idp:'.sha1($c['metadata']), 3600, function () use ($c) {
            $xml = Http::timeout(config('erp.http_timeout'))->get($c['metadata'])->throw()->body();
            $idp = IdPMetadataParser::parseXML($xml)['idp'] ?? [];
            if (empty($idp['entityId']) || empty($idp['singleSignOnService']['url']) || (empty($idp['x509cert']) && empty($idp['x509certMulti']))) {
                throw new BizException('Metadata SAML tidak lengkap. Periksa pengaturan SSO.');
            }

            return $idp;
        });
    }

    protected static function settings(bool $withIdp = true): Settings
    {
        return new Settings([
            'strict' => true, 'baseurl' => url('/'),
            'sp' => ['entityId' => route('saml.metadata'), 'assertionConsumerService' => ['url' => route('saml.terima'), 'binding' => Constants::BINDING_HTTP_POST], 'NameIDFormat' => Constants::NAMEID_UNSPECIFIED],
            'idp' => $withIdp ? static::idp() : [],
            'security' => ['wantAssertionsSigned' => true, 'wantNameId' => true, 'requestedAuthnContext' => false, 'rejectUnsolicitedResponsesWithInResponseTo' => true, 'signatureAlgorithm' => 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256', 'digestAlgorithm' => 'http://www.w3.org/2001/04/xmlenc#sha256'],
        ], ! $withIdp);
    }

    public static function metadata(): string
    {
        return static::settings(false)->getSPMetadata();
    }

    public static function start(): string
    {
        $s = static::settings();
        $r = new AuthnRequest($s, false, false, true);
        $relay = Str::random(48);
        session(['sso' => ['kunci' => 'saml', 'state' => $relay]]);
        Cache::put('saml:minta:'.$relay, $r->getId(), 600);
        $url = $s->getIdPData()['singleSignOnService']['url'];

        return $url.(str_contains($url, '?') ? '&' : '?').http_build_query(['SAMLRequest' => $r->getRequest(), 'RelayState' => $relay]);
    }

    /** Memeriksa jawaban penyedia. Hasilnya dititipkan sebentar sampai browser yang sama mengambilnya. */
    public static function receive(string $answer, string $relay): string
    {
        $r = null;
        $request = $relay !== '' && strlen($relay) < 100 ? Cache::pull('saml:minta:'.$relay) : null;
        if (! $request || $answer === '') {
            throw new BizException('Proses masuk terputus. Ulangi dari awal.');
        }
        try {
            // Pustakanya membandingkan alamat tujuan dengan alamat yang sedang dibuka.
            Utils::setBaseURL(url('/'));
            $_SERVER['REQUEST_URI'] = parse_url(route('saml.terima'), PHP_URL_PATH);
            $_SERVER['QUERY_STRING'] = '';
            $r = new Response(static::settings(), $answer);
            $ok = $r->isValid($request);
        } catch (BizException $e) {
            throw $e;
        } catch (Throwable $e) {
            $e instanceof ValidationError || report($e);
            $ok = false;
        }
        // Satu pernyataan hanya berlaku sekali.
        if (! $ok || ! $r || ! Cache::add('saml:pakai:'.sha1((string) $r->getAssertionId()), 1, 3600)) {
            $r?->getErrorException() && logger()->warning('SAML ditolak: '.$r->getErrorException()->getMessage());
            throw new BizException('Jawaban penyedia akun tidak sah. Ulangi dari awal.');
        }
        $attr = $r->getAttributes();
        $name = (string) $r->getNameId();
        $email = collect(array_filter([config('sso.saml.email'), ...self::EMAIL]))->map(fn ($k) => $attr[$k][0] ?? null)->first(fn ($v) => filter_var($v, FILTER_VALIDATE_EMAIL)) ?? (filter_var($name, FILTER_VALIDATE_EMAIL) ?: null);
        // Kode sementara berganti tiap masuk, jadi yang diingat emailnya.
        $subject = $r->getNameIdFormat() === Constants::NAMEID_TRANSIENT ? mb_strtolower((string) $email) : $name;
        if ($subject === '') {
            throw new BizException('Akun itu tidak menyertakan email.');
        }
        $code = Str::random(48);
        Cache::put('saml:hasil:'.$code, ['relay' => $relay, 'sub' => mb_substr($subject, 0, 190), 'email' => $email], 120);

        return route('sso.kembali', ['penyedia' => 'saml', 'code' => $code, 'state' => $relay]);
    }

    public static function claims(string $code, string $relay): array
    {
        $c = strlen($code) === 48 ? Cache::pull('saml:hasil:'.$code) : null;
        if (! $c || ! hash_equals($c['relay'], $relay)) {
            throw new BizException('Proses masuk terputus. Ulangi dari awal.');
        }

        return ['sub' => $c['sub'], 'email' => $c['email'], 'email_verified' => true];
    }
}
