<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HalamanPublik;
use App\Models\StudioModule;
use App\Services\StudioService;
use Illuminate\Http\Request;

/** Formulir umum dari Studio: diisi siapa pun yang punya tautannya. */
class FormulirController extends Controller
{
    use HalamanPublik;

    protected function form(string $token): StudioModule
    {
        /** @var StudioModule $m */
        $m = $this->byToken(StudioModule::class, $token);
        abort_unless($m->public_form && $m->is_active, 404);

        return $m;
    }

    public function buka(string $token)
    {
        return view('publik.formulir', ['m' => $this->form($token)]);
    }

    public function kirim(Request $request, string $token)
    {
        $m = $this->form($token);
        // Kolom ini tersembunyi; hanya program pengirim spam yang mengisinya.
        if (filled($request->input('situs_web'))) {
            return back()->with('ok', 'Terima kasih, isian Anda sudah kami terima.');
        }

        return $this->attempt(fn () => StudioService::save($m, (array) $request->input('isi', []), null, 'formulir'), 'Terima kasih, isian Anda sudah kami terima.');
    }
}
