<?php

namespace App\Http\Controllers;

use App\Exceptions\BizException;
use App\Models\Company;
use App\Models\Document;
use App\Models\Partner;
use App\Models\RfqBid;
use App\Models\VendorInvoice;
use App\Services\VendorPortalService;
use App\Support\Tenant;
use Illuminate\Http\Request;

/** Portal pemasok di /pemasok/{slug}. Sesinya terpisah dari akun pengguna ERP. */
class PemasokController extends Controller
{
    protected Company $c;

    protected function company(string $slug): Company
    {
        $this->c = Company::where('slug', $slug)->where('is_active', true)->firstOrFail();
        Tenant::set($this->c);

        return $this->c;
    }

    protected function partner(): ?Partner
    {
        $id = session('pemasok.'.$this->c->id);

        return $id ? Partner::where('is_vendor', true)->where('is_blocked', false)->find($id) : null;
    }

    protected function back(callable $do, string $ok)
    {
        try {
            $do();
        } catch (BizException $e) {
            return back()->withInput()->with('galat', $e->getMessage());
        }

        return back()->with('ok', $ok);
    }

    public function index(string $slug)
    {
        $c = $this->company($slug);
        $p = $this->partner();
        if (! $p) {
            return view('publik.pemasok-masuk', ['c' => $c, 'daftar' => (bool) Tenant::setting('purchase.vendor_signup', false)]);
        }

        return view('publik.pemasok', [
            'c' => $c, 'p' => $p,
            'rfq' => RfqBid::with('document')->where('partner_id', $p->id)->latest('id')->limit(50)->get()->filter(fn ($b) => $b->document),
            'po' => Document::where('type', 'pesanan_beli')->where('partner_id', $p->id)->whereIn('status', ['terbuka', 'selesai'])->latest('date')->limit(100)->get(),
            'kiriman' => VendorInvoice::with('document', 'order')->where('partner_id', $p->id)->latest('id')->limit(100)->get(),
            'tagihan' => Document::where('type', 'faktur_beli')->where('partner_id', $p->id)->whereIn('status', ['terbuka', 'selesai'])->latest('date')->limit(100)->get(),
        ]);
    }

    public function kode(Request $request, string $slug)
    {
        $this->company($slug);
        $data = $request->validate(['email' => 'required|email|max:150']);
        VendorPortalService::sendCode($data['email']);

        // Jawabannya sama untuk email yang dikenal maupun tidak.
        return back()->withInput()->with('ok', 'Bila email itu terdaftar, kode masuk sudah kami kirim. Periksa juga folder spam.')->with('minta', true);
    }

    public function masuk(Request $request, string $slug)
    {
        $c = $this->company($slug);
        $data = $request->validate(['email' => 'required|email|max:150', 'kode' => 'required|string|max:10']);
        try {
            $p = VendorPortalService::login($data['email'], $data['kode']);
        } catch (BizException $e) {
            return back()->withInput()->with('galat', $e->getMessage())->with('minta', true);
        }
        $request->session()->regenerate();
        session(['pemasok.'.$c->id => $p->id]);

        return redirect()->route('pemasok', $c->slug);
    }

    public function keluar(string $slug)
    {
        $c = $this->company($slug);
        session()->forget('pemasok.'.$c->id);

        return redirect()->route('pemasok', $c->slug);
    }

    public function daftar(string $slug)
    {
        $c = $this->company($slug);
        abort_unless((bool) Tenant::setting('purchase.vendor_signup', false), 404);

        return view('publik.pemasok-daftar', ['c' => $c]);
    }

    public function simpan(Request $request, string $slug)
    {
        $c = $this->company($slug);
        abort_unless((bool) Tenant::setting('purchase.vendor_signup', false), 404);
        $data = $request->validate(['name' => 'required|string|max:150', 'contact_person' => 'required|string|max:100', 'email' => 'required|email|max:150', 'phone' => 'required|string|max:30', 'npwp' => 'nullable|string|max:30', 'address' => 'required|string|max:500', 'city' => 'nullable|string|max:100', 'vendor_profile' => 'required|string|max:2000'], [], ['name' => 'nama perusahaan', 'contact_person' => 'kontak', 'phone' => 'telepon', 'address' => 'alamat', 'city' => 'kota', 'vendor_profile' => 'barang atau jasa']);

        return $this->back(fn () => VendorPortalService::register($data), "Pendaftaran Anda diterima. {$c->name} akan memeriksanya dan membalas lewat email.");
    }

    protected function order(string $slug, int $id): array
    {
        $this->company($slug);
        $p = $this->partner() ?? abort(redirect()->route('pemasok', $slug));

        return [$p, Document::where('type', 'pesanan_beli')->where('partner_id', $p->id)->whereIn('status', ['terbuka', 'selesai'])->findOrFail($id)];
    }

    public function pesanan(string $slug, int $id)
    {
        [$p, $po] = $this->order($slug, $id);

        return view('publik.pemasok-pesanan', ['c' => $this->c, 'p' => $p, 'd' => $po->load('lines.unit'), 'kiriman' => VendorInvoice::where('order_id', $po->id)->latest('id')->get()]);
    }

    public function cetak(string $slug, int $id)
    {
        [, $po] = $this->order($slug, $id);

        return app('dompdf.wrapper')->loadView('cetak.dokumen', ['doc' => $po->load('lines.product', 'lines.unit', 'lines.tax', 'partner', 'salesperson', 'warehouse'), 'c' => $this->c, 'logo' => null])->stream(str_replace('/', '-', $po->number).'.pdf');
    }

    public function konfirmasi(Request $request, string $slug, int $id)
    {
        [, $po] = $this->order($slug, $id);
        $data = $request->validate(['janji' => 'required|date|after_or_equal:today', 'catatan' => 'nullable|string|max:500'], [], ['janji' => 'tanggal kirim']);

        return $this->back(fn () => VendorPortalService::confirmOrder($po, $data['janji'], $data['catatan'] ?? null), 'Pesanan dikonfirmasi. Terima kasih.');
    }

    public function faktur(Request $request, string $slug, int $id)
    {
        [$p, $po] = $this->order($slug, $id);
        $data = $request->validate(['number' => 'required|string|max:100', 'date' => 'required|date|before_or_equal:today', 'amount' => 'required|numeric|gt:0|max:999999999999', 'tax_number' => 'nullable|string|max:30', 'notes' => 'nullable|string|max:500', 'berkas' => 'required|file|mimes:pdf,jpg,jpeg,png|max:10240'], [], ['number' => 'nomor faktur', 'date' => 'tanggal', 'amount' => 'jumlah', 'tax_number' => 'nomor faktur pajak']);
        unset($data['berkas']);

        return $this->back(fn () => VendorPortalService::submitInvoice($p, $po, $data, $request->file('berkas')->store('berkas/'.$this->c->id, 'local')), 'Faktur terkirim. Statusnya bisa dilihat di portal ini.');
    }
}
