<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HalamanPublik;
use App\Models\Conversation;
use App\Services\InboxService;
use App\Services\MarketplaceSync;
use App\Support\Tenant;
use Illuminate\Http\Request;

/** Pesan pelanggan yang datang dari luar: WhatsApp, marketplace, dan obrolan di situs. */
class KotakMasukController extends Controller
{
    use HalamanPublik;

    /** Meta memeriksa alamat ini dengan GET, lalu mengirim pesan dengan POST yang ditandatangani. */
    public function whatsapp(Request $request, string $slug)
    {
        $this->company($slug);
        if ($request->isMethod('get')) {
            abort_unless($request->query('hub_mode') === 'subscribe' && hash_equals(InboxService::hook(), (string) $request->query('hub_verify_token')), 403);

            return response((string) $request->query('hub_challenge'), 200, ['Content-Type' => 'text/plain']);
        }
        $secret = (string) Tenant::setting('whatsapp.secret');
        abort_unless($secret !== '' && hash_equals('sha256='.hash_hmac('sha256', $request->getContent(), $secret), (string) $request->header('X-Hub-Signature-256')), 403);
        InboxService::fromWhatsapp($request->json()->all());

        return response('OK');
    }

    /** Fonnte tidak menandatangani kirimannya, jadi alamatnya sendiri memuat kunci acak. */
    public function fonnte(Request $request, string $slug, string $kunci)
    {
        $this->company($slug);
        abort_unless(hash_equals(InboxService::hook(), $kunci), 404);
        InboxService::fromFonnte($request->all());

        return response('OK');
    }

    public function marketplace(Request $request, string $platform)
    {
        abort_unless(in_array($platform, ['tiktok', 'lazada'], true), 404);
        abort_unless(MarketplaceSync::notify($platform, $request->getContent(), (string) $request->header('Authorization')), 401);

        return response()->json(['code' => 0]);
    }

    protected function open(string $slug): void
    {
        $this->company($slug);
        abort_unless((bool) Tenant::setting('inbox.site.on'), 404);
    }

    /** Percakapan pengunjung dikenali dari kunci acak yang disimpan di browsernya. */
    protected function visitor(Request $request): string
    {
        $key = (string) $request->input('kunci');
        abort_unless((bool) preg_match('/^[a-f0-9]{32,64}$/', $key), 422);

        return hash('sha256', $key);
    }

    public function situs(string $slug)
    {
        $this->open($slug);

        return response()->view('publik.obrolan', ['slug' => $slug])->header('Content-Security-Policy', 'frame-ancestors *');
    }

    public function pesan(Request $request, string $slug)
    {
        $this->open($slug);
        $c = Conversation::where('channel', 'situs')->where('external_id', $this->visitor($request))->first();
        $rows = $c ? $c->messages()->whereIn('direction', ['masuk', 'keluar'])->where('id', '>', (int) $request->query('sejak', 0))->oldest('id')->limit(100)->get() : collect();

        return response()->json($rows->map(fn ($m) => ['id' => $m->id, 'saya' => $m->direction === 'masuk', 'teks' => $m->body, 'jam' => $m->at->format('H:i')])->values())->header('Cache-Control', 'no-store');
    }

    public function kirim(Request $request, string $slug)
    {
        $this->open($slug);
        $key = $this->visitor($request);
        $d = $request->validate(['nama' => 'nullable|string|max:80', 'kontak' => 'nullable|string|max:120', 'teks' => 'required|string|max:2000']);
        $m = InboxService::receive('situs', $key, ['nama' => trim($d['nama'] ?? '') ?: 'Pengunjung situs', 'kontak' => trim($d['kontak'] ?? '') ?: null], ['teks' => $d['teks']]);

        return response()->json(['id' => $m?->id]);
    }
}
