<?php

namespace App\Http\Controllers;

use App\Exceptions\BizException;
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
}
