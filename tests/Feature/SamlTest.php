<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserIdentity;
use Illuminate\Testing\TestResponse;
use OneLogin\Saml2\Utils;
use Tests\ErpTestCase;

/** Masuk lewat SAML dengan penyedia tiruan yang menandatangani jawabannya sendiri. */
class SamlTest extends ErpTestCase
{
    protected static array $pair = [];

    protected function setUp(): void
    {
        parent::setUp();
        auth()->logout();
        if (! self::$pair) {
            foreach ([0, 1] as $i) {
                $k = openssl_pkey_new(['private_key_bits' => 2048]);
                openssl_x509_export(openssl_csr_sign(openssl_csr_new(['commonName' => "idp$i"], $k), null, $k, 30), $c);
                openssl_pkey_export($k, $p);
                self::$pair[$i] = [$p, $c];
            }
        }
        config(['sso.saml' => ['label' => 'Akun SAML', 'metadata' => null, 'entity' => 'https://idp.contoh.test', 'url' => 'https://idp.contoh.test/sso', 'cert' => self::$pair[0][1], 'email' => null, 'trust_email' => true]]);
    }

    protected function minta(): array
    {
        $to = $this->get('/masuk/saml')->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://idp.contoh.test/sso?', $to);
        parse_str(parse_url($to, PHP_URL_QUERY), $q);
        preg_match('/\bID="([^"]+)"/', gzinflate(base64_decode($q['SAMLRequest'])), $m);

        return [$m[1], $q['RelayState']];
    }

    protected function jawab(string $id, array $a = [], int $kunci = 0, ?callable $ubah = null): string
    {
        $a += ['email' => 'pemilik@contoh.test', 'aud' => route('saml.metadata'), 'dest' => route('saml.terima'), 'nama' => 'u-1', 'pernyataan' => '_a'.bin2hex(random_bytes(8))];
        $t = fn (int $s) => gmdate('Y-m-d\TH:i:s\Z', time() + $s);
        $assertion = '<saml:Assertion xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" ID="'.$a['pernyataan'].'" Version="2.0" IssueInstant="'.$t(0).'"><saml:Issuer>https://idp.contoh.test</saml:Issuer>'
            .'<saml:Subject><saml:NameID Format="urn:oasis:names:tc:SAML:2.0:nameid-format:persistent">'.$a['nama'].'</saml:NameID><saml:SubjectConfirmation Method="urn:oasis:names:tc:SAML:2.0:cm:bearer"><saml:SubjectConfirmationData NotOnOrAfter="'.$t(300).'" Recipient="'.$a['dest'].'" InResponseTo="'.$id.'"/></saml:SubjectConfirmation></saml:Subject>'
            .'<saml:Conditions NotBefore="'.$t(-60).'" NotOnOrAfter="'.$t(300).'"><saml:AudienceRestriction><saml:Audience>'.$a['aud'].'</saml:Audience></saml:AudienceRestriction></saml:Conditions>'
            .'<saml:AuthnStatement AuthnInstant="'.$t(0).'" SessionIndex="s1"><saml:AuthnContext><saml:AuthnContextClassRef>urn:oasis:names:tc:SAML:2.0:ac:classes:Password</saml:AuthnContextClassRef></saml:AuthnContext></saml:AuthnStatement>'
            .'<saml:AttributeStatement><saml:Attribute Name="email"><saml:AttributeValue>'.$a['email'].'</saml:AttributeValue></saml:Attribute></saml:AttributeStatement></saml:Assertion>';
        $signed = preg_replace('/^<\?xml[^>]*>\s*/', '', Utils::addSign($assertion, ...self::$pair[$kunci]));
        // Skema SAML menaruh tanda tangan tepat setelah Issuer.
        $signed = preg_replace('#(<ds:Signature.*</ds:Signature>)(<saml:Issuer>.*?</saml:Issuer>)#s', '$2$1', $signed);
        $xml = '<samlp:Response xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol" xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" ID="_r'.bin2hex(random_bytes(8)).'" Version="2.0" IssueInstant="'.$t(0).'" Destination="'.$a['dest'].'" InResponseTo="'.$id.'"><saml:Issuer>https://idp.contoh.test</saml:Issuer><samlp:Status><samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Success"/></samlp:Status>'.$signed.'</samlp:Response>';

        return base64_encode($ubah ? $ubah($xml) : $xml);
    }

    protected function kirim(string $jawaban, string $relay): TestResponse
    {
        return $this->post('/masuk/saml/terima', ['SAMLResponse' => $jawaban, 'RelayState' => $relay]);
    }

    public function test_masuk_dan_semua_jawaban_palsu_ditolak(): void
    {
        $this->owner->update(['email' => 'pemilik@contoh.test']);
        User::factory()->create(['is_active' => true, 'email' => 'lain@contoh.test']);
        $this->get('/app/login')->assertSee('Akun SAML');
        $this->get('/masuk/saml/metadata')->assertOk()->assertSee('AssertionConsumerService', false)->assertSee(route('saml.terima'), false);

        $tolak = function (callable $buat) {
            [$id, $relay] = $this->minta();
            $this->kirim($buat($id), $relay)->assertRedirect('/app/login');
            $this->assertGuest();
        };
        $tolak(fn ($id) => $this->jawab($id, [], 1));
        $tolak(fn ($id) => $this->jawab($id, [], 0, fn ($x) => str_replace('pemilik@contoh.test', 'lain@contoh.test', $x)));
        $tolak(fn ($id) => $this->jawab($id, [], 0, fn ($x) => preg_replace('#<ds:Signature.*</ds:Signature>#s', '', $x)));
        $tolak(fn ($id) => $this->jawab($id, ['aud' => 'https://aplikasi-lain.test']));
        $tolak(fn ($id) => $this->jawab($id, ['dest' => 'https://aplikasi-lain.test/terima']));
        $tolak(fn ($id) => $this->jawab('_bukan_permintaan_kita'));
        $tolak(fn () => 'bukan-xml');

        [$id, $relay] = $this->minta();
        $jawaban = $this->jawab($id);
        $ke = $this->kirim($jawaban, $relay)->assertStatus(303)->headers->get('Location');
        $this->kirim($jawaban, $relay)->assertRedirect('/app/login');
        $this->get($ke)->assertRedirect('/app');
        $this->assertAuthenticatedAs($this->owner);
        $this->assertSame($this->owner->id, UserIdentity::where('provider', 'saml')->where('subject', 'u-1')->sole()->user_id);
        auth()->logout();
        $this->get($ke)->assertRedirect('/app/login');
        $this->assertGuest();

        // Email yang tidak terdaftar tidak membuat akun baru.
        [$id, $relay] = $this->minta();
        $ke = $this->kirim($this->jawab($id, ['email' => 'orang@luar.test', 'nama' => 'u-9']), $relay)->headers->get('Location');
        $this->get($ke)->assertRedirect('/app/login');
        $this->assertGuest();
    }

    public function test_hasil_masuk_tidak_bisa_dipakai_browser_lain(): void
    {
        $this->owner->update(['email' => 'pemilik@contoh.test']);
        [$id, $relay] = $this->minta();
        $ke = $this->kirim($this->jawab($id), $relay)->headers->get('Location');
        $this->flushSession();
        $this->get($ke)->assertRedirect('/app/login');
        $this->assertGuest();
    }
}
