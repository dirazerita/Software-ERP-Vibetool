<?php

namespace App\Http\Controllers;

use App\Exceptions\BizException;
use App\Models\Applicant;
use App\Models\BaseModel;
use App\Models\Company;
use App\Models\CourseEnrollment;
use App\Models\Document;
use App\Models\JobOpening;
use App\Models\KbArticle;
use App\Models\Partner;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\RfqBid;
use App\Models\SignRequest;
use App\Models\Ticket;
use App\Services\BankFeedService;
use App\Services\DocumentService;
use App\Services\GatewayService;
use App\Services\MekariService;
use App\Services\PortalService;
use App\Services\ProjectService;
use App\Services\PurchaseService;
use App\Services\StockService;
use App\Support\Pdf;
use App\Support\Tenant;
use Closure;
use Filament\Notifications\Notification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** Halaman tanpa login: dibuka lewat tautan bertoken atau alamat perusahaan. */
class PublikController extends Controller
{
    protected function byToken(string $class, string $token, string $column = 'token'): BaseModel
    {
        abort_if(strlen($token) < 20, 404);
        $record = $class::withoutGlobalScopes()->where($column, $token)->firstOrFail();
        abort_unless($record->company?->is_active, 404);
        Tenant::set($record->company);

        return $record;
    }

    protected function company(string $slug): Company
    {
        $c = Company::where('slug', $slug)->where('is_active', true)->firstOrFail();
        Tenant::set($c);

        return $c;
    }

    /** Aturan bisnis yang dilanggar tampil sebagai pesan di halaman yang sama. */
    protected function attempt(Closure $do, string $ok)
    {
        try {
            $result = $do();
        } catch (BizException $e) {
            return back()->withInput()->with('galat', $e->getMessage());
        }

        return $result instanceof Response ? $result : back()->with('ok', $ok);
    }

    public function portal(string $token)
    {
        $p = $this->byToken(Partner::class, $token, 'portal_token');
        $docs = fn (array $types) => Document::whereIn('type', $types)->where('partner_id', $p->id)->whereIn('status', ['terbuka', 'selesai'])->latest('date')->limit(50)->get();

        return view('publik.portal', ['p' => $p, 'faktur' => $docs(['faktur_jual']), 'pesanan' => $docs(['pesanan_jual', 'penawaran']), 'tiket' => Ticket::where('partner_id', $p->id)->latest('id')->limit(30)->get()]);
    }

    public function portalTiket(Request $request, string $token)
    {
        $p = $this->byToken(Partner::class, $token, 'portal_token');
        $data = $request->validate(['subject' => 'required|string|max:200', 'description' => 'required|string|max:5000'], [], ['subject' => 'judul', 'description' => 'penjelasan']);
        $t = ProjectService::createTicket($data + ['partner_id' => $p->id, 'contact_name' => $p->contact_person ?: $p->name, 'contact_email' => $p->email, 'channel' => 'portal']);

        return redirect()->route('tiket.lihat', $t->token)->with('ok', 'Tiket '.$t->number.' dibuat.');
    }

    protected function openDoc(string $token): Document
    {
        /** @var Document $doc */
        $doc = $this->byToken(Document::class, $token);
        abort_unless(in_array($doc->type, ['penawaran', 'pesanan_jual', 'faktur_jual'], true) && in_array($doc->status, ['terbuka', 'selesai', 'ditolak'], true), 404);

        return $doc;
    }

    public function dokumen(string $token)
    {
        $doc = $this->openDoc($token)->load('lines.unit', 'partner');

        return view('publik.dokumen', ['doc' => $doc, 'bisaBayar' => $doc->type === 'faktur_jual' && $doc->status === 'terbuka' && $doc->currency === 'IDR' && GatewayService::enabled()]);
    }

    public function unduh(string $token)
    {
        $doc = $this->openDoc($token)->load('lines.product', 'lines.unit', 'lines.tax', 'partner', 'salesperson', 'warehouse');

        return Pdf::make('cetak.dokumen', ['doc' => $doc], official: true)->stream($doc->number);
    }

    public function jawab(Request $request, string $token)
    {
        $doc = $this->openDoc($token);
        $data = $request->validate(['jawaban' => 'required|in:terima,tolak', 'nama' => 'required|string|max:100', 'catatan' => 'nullable|string|max:1000']);

        return $this->attempt(function () use ($doc, $data) {
            DB::transaction(function () use ($doc, $data) {
                $doc = Document::lockForUpdate()->findOrFail($doc->id);
                if ($doc->type !== 'penawaran' || $doc->status !== 'terbuka' || ! empty($doc->meta['jawaban'])) {
                    throw new BizException('Penawaran ini sudah dijawab atau ditutup.');
                }
                if ($doc->due_date && $doc->due_date < now()->startOfDay()) {
                    throw new BizException('Masa berlaku penawaran ini sudah lewat. Hubungi kami untuk harga baru.');
                }
                $doc->comments()->create(['body' => ($data['jawaban'] === 'terima' ? 'Penawaran disetujui' : 'Penawaran ditolak').' oleh '.$data['nama'].($data['catatan'] ?? null ? ': '.$data['catatan'] : ''), 'author_name' => $data['nama'], 'is_public' => true]);
                $doc->update(['meta' => array_merge($doc->meta ?? [], ['jawaban' => $data['jawaban'], 'oleh' => $data['nama'], 'pada' => now()->toDateTimeString()])]);
                // Persetujuan pelanggan menyiapkan draf pesanan; petugas yang mengonfirmasinya.
                $data['jawaban'] === 'terima' ? DocumentService::convert($doc, 'pesanan_jual') : $doc->update(['status' => 'ditolak']);
                if ($doc->user) {
                    Notification::make()->title('Penawaran '.$doc->number.' '.($data['jawaban'] === 'terima' ? 'disetujui' : 'ditolak').' pelanggan')->body($data['nama'])->sendToDatabase($doc->user);
                }
            });
        }, $data['jawaban'] === 'terima' ? 'Terima kasih. Pesanan Anda sedang kami siapkan.' : 'Terima kasih atas jawaban Anda.');
    }

    public function bayar(string $token)
    {
        $doc = $this->openDoc($token);

        return $this->attempt(fn () => redirect()->away(GatewayService::createLink($doc)), '');
    }

    public function tiket(string $token)
    {
        $t = $this->byToken(Ticket::class, $token);

        return view('publik.tiket', ['t' => $t, 'pesan' => $t->comments()->with('user')->where('is_public', true)->reorder('id')->get()]);
    }

    public function balasTiket(Request $request, string $token)
    {
        $t = $this->byToken(Ticket::class, $token);
        $data = $request->validate(['pesan' => 'required_without:nilai|nullable|string|max:5000', 'nilai' => 'nullable|integer|between:1,5']);
        if (! empty($data['nilai'])) {
            $t->resolved_at && $t->update(['rating' => $data['nilai']]);

            return back()->with('ok', 'Terima kasih atas penilaian Anda.');
        }
        $t->comments()->create(['body' => $data['pesan'], 'author_name' => $t->contact_name ?: 'Pelanggan', 'is_public' => true]);
        $t->update(['status' => 'baru', 'resolved_at' => null]);

        return back()->with('ok', 'Pesan terkirim.');
    }

    public function bantuan(Request $request, string $slug)
    {
        $c = $this->company($slug);
        $q = mb_substr((string) $request->query('cari'), 0, 100);

        return view('publik.bantuan', ['c' => $c, 'cari' => $q, 'artikel' => KbArticle::where('is_public', true)->when($q, fn ($x) => $x->where(fn ($x) => $x->whereLike('title', "%$q%")->orWhereLike('body', "%$q%")))->orderBy('category')->orderBy('title')->limit(100)->get()]);
    }

    public function artikel(string $slug, string $artikel)
    {
        $c = $this->company($slug);
        $a = KbArticle::where('is_public', true)->where('slug', $artikel)->firstOrFail();
        KbArticle::withoutEvents(fn () => $a->increment('views'));

        return view('publik.artikel', ['c' => $c, 'a' => $a]);
    }

    public function kirimTiket(Request $request, string $slug)
    {
        $this->company($slug);
        $data = $request->validate(['contact_name' => 'required|string|max:100', 'contact_email' => 'required|email|max:150', 'subject' => 'required|string|max:200', 'description' => 'required|string|max:5000'], [], ['contact_name' => 'nama', 'contact_email' => 'email', 'subject' => 'judul', 'description' => 'penjelasan']);
        $t = ProjectService::createTicket($data + ['channel' => 'web', 'partner_id' => Partner::where('email', $data['contact_email'])->value('id')]);

        return redirect()->route('tiket.lihat', $t->token)->with('ok', 'Tiket '.$t->number.' dibuat. Simpan alamat halaman ini.');
    }

    public function ttd(string $token)
    {
        $r = $this->byToken(SignRequest::class, $token);
        abort_unless($r->signable, 404);

        return view('publik.ttd', ['r' => $r, 'isi' => $r->signable, 'utuh' => $r->content_hash === PortalService::hash($r->signable)]);
    }

    public function tandaTangan(Request $request, string $token)
    {
        $r = $this->byToken(SignRequest::class, $token);
        $data = $request->validate(['nama' => 'required|string|max:100', 'gambar' => 'required|string|max:400000', 'setuju' => 'accepted']);

        return $this->attempt(fn () => PortalService::sign($r, $data['gambar'], $data['nama'], $request->ip()), 'Dokumen sudah ditandatangani. Terima kasih.');
    }

    /** Sertifikat kursus. Alamatnya bisa dipakai siapa pun untuk memeriksa keasliannya. */
    public function sertifikat(string $token)
    {
        $e = $this->byToken(CourseEnrollment::class, $token)->load('course', 'employee');
        abort_unless($e->status === 'lulus', 404);

        return Pdf::make('cetak.sertifikat', ['e' => $e], 'a4', 'landscape', true)->stream($e->certificate_no);
    }

    public function vendor(string $token)
    {
        $b = $this->byToken(RfqBid::class, $token)->load('document', 'partner', 'lines.documentLine.unit');

        return view('publik.vendor', ['b' => $b]);
    }

    public function kirimPenawaran(Request $request, string $token)
    {
        $b = $this->byToken(RfqBid::class, $token);
        $data = $request->validate(['harga' => 'required|array', 'harga.*' => 'nullable|numeric|min:0', 'hari' => 'nullable|integer|min:0|max:365', 'catatan' => 'nullable|string|max:1000']);

        return $this->attempt(fn () => PurchaseService::submitBid($b, $data['harga'], isset($data['hari']) ? (int) $data['hari'] : null, $data['catatan'] ?? null), 'Penawaran Anda sudah kami terima.');
    }

    public function karier(string $slug, ?string $job = null)
    {
        $c = $this->company($slug);
        $open = fn () => JobOpening::with('department')->where('status', 'dibuka')->where(fn ($q) => $q->whereNull('closes_at')->orWhere('closes_at', '>=', now()->format('Y-m-d')));

        return $job ? view('publik.lamar', ['c' => $c, 'j' => $open()->where('slug', $job)->firstOrFail()]) : view('publik.karier', ['c' => $c, 'lowongan' => $open()->orderByDesc('id')->get()]);
    }

    public function lamar(Request $request, string $slug, string $job)
    {
        $c = $this->company($slug);
        $j = JobOpening::where('status', 'dibuka')->where('slug', $job)->firstOrFail();
        $data = $request->validate(['name' => 'required|string|max:100', 'email' => 'required|email|max:150', 'phone' => 'required|string|max:30', 'cover' => 'nullable|string|max:3000', 'cv' => 'required|file|mimes:pdf,doc,docx|max:5120'], [], ['name' => 'nama', 'phone' => 'telepon', 'cv' => 'CV']);
        $path = $request->file('cv')->store('berkas/'.$c->id, 'local');
        unset($data['cv']);
        Applicant::create($data + ['job_opening_id' => $j->id, 'resume' => $path]);

        return back()->with('ok', 'Lamaran Anda sudah kami terima.');
    }

    protected function shop(string $slug): Company
    {
        $c = $this->company($slug);
        abort_unless((bool) Tenant::setting('shop.open', false), 404);

        return $c;
    }

    protected function goods()
    {
        return Product::with('unit')->where('is_active', true)->where('is_sold', true)->where('shop_visible', true);
    }

    public function toko(Request $request, string $slug)
    {
        $c = $this->shop($slug);
        $q = mb_substr((string) $request->query('cari'), 0, 100);
        $cat = (int) $request->query('kategori');

        return view('publik.toko', ['c' => $c, 'cari' => $q, 'kat' => $cat, 'kategori' => ProductCategory::whereIn('id', $this->goods()->select('category_id'))->orderBy('name')->pluck('name', 'id'),
            'barang' => $this->goods()->when($q, fn ($x) => $x->whereLike('name', "%$q%"))->when($cat, fn ($x) => $x->where('category_id', $cat))->orderBy('name')->paginate(24)->withQueryString(), 'isi' => array_sum(session('keranjang.'.$c->id, []))]);
    }

    public function keranjang(string $slug)
    {
        $c = $this->shop($slug);
        $cart = session('keranjang.'.$c->id, []);

        return view('publik.keranjang', ['c' => $c, 'cart' => $cart, 'barang' => $this->goods()->whereIn('id', array_keys($cart))->get(), 'ongkir' => (float) Tenant::setting('shop.shipping', 0)]);
    }

    public function isiKeranjang(Request $request, string $slug)
    {
        $c = $this->shop($slug);
        $data = $request->validate(['id' => 'required|integer', 'qty' => 'required|integer|min:0|max:999', 'tambah' => 'nullable|boolean']);
        $this->goods()->findOrFail($data['id']);
        $cart = session('keranjang.'.$c->id, []);
        $qty = min(999, $data['qty'] + (! empty($data['tambah']) ? ($cart[$data['id']] ?? 0) : 0));
        if ($qty > 0) {
            $cart[$data['id']] = $qty;
        } else {
            unset($cart[$data['id']]);
        }
        session(['keranjang.'.$c->id => $cart]);

        return back()->with('ok', 'Keranjang diperbarui.');
    }

    public function pesan(Request $request, string $slug)
    {
        $c = $this->shop($slug);
        $cart = session('keranjang.'.$c->id, []);
        $data = $request->validate(['nama' => 'required|string|max:100', 'telepon' => 'required|string|max:30', 'email' => 'nullable|email|max:150', 'alamat' => 'required|string|max:500', 'catatan' => 'nullable|string|max:500']);

        return $this->attempt(function () use ($c, $cart, $data) {
            $goods = $this->goods()->whereIn('id', array_keys($cart))->get();
            if ($goods->isEmpty()) {
                throw new BizException('Keranjang masih kosong.');
            }
            foreach ($goods as $p) {
                if ($p->type === 'stok' && ! Tenant::setting('stock.allow_negative', false) && $p->qty_on_hand - StockService::reserved($p->id) < $cart[$p->id]) {
                    throw new BizException('Stok '.$p->name.' tidak cukup. Kurangi jumlahnya.');
                }
            }
            $doc = DB::transaction(function () use ($goods, $cart, $data) {
                // Pembeli toko tidak pernah dicocokkan ke mitra lama, supaya harga dan limit khusus mitra tidak bisa dipakai orang lain.
                $partner = Partner::create(['name' => $data['nama'], 'kind' => 'perorangan', 'phone' => $data['telepon'], 'whatsapp' => $data['telepon'], 'email' => $data['email'] ?? null, 'address' => $data['alamat'], 'group' => 'Toko online']);
                $order = DocumentService::create('pesanan_jual', ['partner_id' => $partner->id, 'channel' => 'toko', 'ship_address' => $data['alamat'], 'notes' => $data['catatan'] ?? null, 'shipping' => (float) Tenant::setting('shop.shipping', 0)], $goods->map(fn ($p) => ['product_id' => $p->id, 'qty' => $cart[$p->id]])->values()->all());
                $order = DocumentService::submit($order);
                if ($order->status !== 'terbuka' || ! GatewayService::enabled()) {
                    return $order;
                }

                return DocumentService::submit(DocumentService::convert($order, 'faktur_jual'));
            });
            session()->forget('keranjang.'.$c->id);

            return $doc->status === 'terbuka' ? redirect()->route('dokumen.publik', $doc->token)->with('ok', 'Pesanan '.$doc->number.' diterima. Simpan alamat halaman ini.') : redirect()->route('toko', $c->slug)->with('ok', 'Pesanan '.$doc->number.' kami terima dan sedang diperiksa.');
        }, '');
    }

    public function webhook(Request $request, string $slug, string $provider)
    {
        $this->company($slug);

        return GatewayService::notify($provider, $request) ? response()->json(['ok' => true]) : response()->json(['ok' => false], 403);
    }

    public function webhookBank(Request $request, string $slug)
    {
        $this->company($slug);

        return BankFeedService::notify($request) ? response()->json(['ok' => true]) : response()->json(['ok' => false], 403);
    }

    /** Isi kiriman tidak dipercaya; hanya menjadi tanda untuk membaca ulang status dari Mekari. */
    public function webhookMekari(string $token)
    {
        $r = $this->byToken(SignRequest::class, $token);
        rescue(fn () => MekariService::refreshSign($r));

        return response()->json(['ok' => true]);
    }
}
