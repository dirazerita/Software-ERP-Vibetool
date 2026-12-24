<?php

namespace App\Http\Controllers;

use App\Exceptions\BizException;
use App\Services\SamlService;
use App\Services\SsoService;
use Illuminate\Http\Request;

class SsoController extends Controller
{
    public function mulai(string $penyedia)
    {
        try {
            return redirect()->away(SsoService::start($penyedia));
        } catch (BizException $e) {
            return redirect('/app/login')->with('galat_sso', $e->getMessage());
        }
    }

    public function kembali(Request $request, string $penyedia)
    {
        try {
            $user = SsoService::finish($penyedia, $request->query('code'), $request->query('state'));
        } catch (BizException $e) {
            return redirect('/app/login')->with('galat_sso', $e->getMessage());
        }
        auth()->login($user);
        $request->session()->regenerate();

        return redirect()->intended('/app');
    }

    /** Jawaban SAML dikirim penyedia lewat formulir, jadi sesi baru dibuka di langkah berikutnya. */
    public function saml(Request $request)
    {
        try {
            return redirect()->to(SamlService::receive((string) $request->input('SAMLResponse'), (string) $request->input('RelayState')), 303);
        } catch (BizException $e) {
            return redirect('/app/login', 303)->with('galat_sso', $e->getMessage());
        }
    }

    public function samlMetadata()
    {
        return response(SamlService::metadata(), 200, ['Content-Type' => 'application/samlmetadata+xml']);
    }
}
