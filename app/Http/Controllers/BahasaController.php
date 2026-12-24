<?php

namespace App\Http\Controllers;

use App\Support\Kamus;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/** Mengganti bahasa layar dan mengingatnya di akun serta di browser ini. */
class BahasaController extends Controller
{
    public function __invoke(Request $request, string $kode)
    {
        abort_unless(isset(Kamus::BAHASA[$kode]), 404);
        $request->user()?->update(['locale' => $kode]);

        return redirect()->back(fallback: '/app')->withCookie(Cookie::forever('bahasa', $kode));
    }
}
