<?php

namespace App\Http\Controllers;

use App\Exceptions\BizException;
use App\Models\Announcement;
use App\Models\ApiToken;
use App\Models\Approval;
use App\Models\Attendance;
use App\Models\Company;
use App\Models\Document;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Partner;
use App\Models\PosRegister;
use App\Models\PosSession;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Services\ApprovalService;
use App\Services\HrService;
use App\Services\PosService;
use App\Support\Perm;
use App\Support\Photo;
use App\Support\Rp;
use App\Support\Tenant;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;

/** Layanan untuk aplikasi Android dan kasir luring. Aturannya memakai kelas yang sama dengan layar web. */
class PonselController extends Controller
{
    protected const DAYS = 60;

    protected function guard(Closure $do)
    {
        try {
            return response()->json(['data' => $do()]);
        } catch (BizException $e) {
            return response()->json(['pesan' => $e->getMessage()], 422);
        }
    }

    public function masuk(Request $request)
    {
        $data = $request->validate(['email' => 'required|string|max:200', 'sandi' => 'required|string|max:200', 'kode' => 'nullable|string|max:50', 'perangkat' => 'nullable|string|max:100', 'perusahaan' => 'nullable|integer']);
        $key = 'ponsel:'.sha1(mb_strtolower($data['email']).'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($key, 6)) {
            return response()->json(['pesan' => 'Terlalu banyak percobaan. Coba lagi dalam '.RateLimiter::availableIn($key).' detik.'], 429);
        }
        RateLimiter::hit($key, 60);
        $user = User::whereRaw('LOWER(email) = ?', [mb_strtolower(trim($data['email']))])->first();
        // Sandi tetap dihitung walau emailnya tidak ada, supaya lamanya jawaban tidak membocorkan email terdaftar.
        $right = Hash::check($data['sandi'], $user?->password ?? '$2y$12$BEin/BUmYfUtq1LS7xO5Kel3NKJoozH8qjgGGyt1iZUDINh.YQjL2');
        if (! $user || ! $right || ! $user->is_active) {
            return response()->json(['pesan' => 'Email atau kata sandi salah.'], 401);
        }
        if ($user->app_authentication_secret) {
            if (empty($data['kode'])) {
                return response()->json(['pesan' => 'Masukkan kode dari aplikasi autentikator.', 'butuh_kode' => true], 409);
            }
            $app = collect(filament()->getPanel('app')->getMultiFactorAuthenticationProviders())->first();
            $code = trim($data['kode']);
            if (! $app->verifyCode($code, $user->app_authentication_secret, shouldPreventCodeReuse: true) && ! $app->verifyRecoveryCode($code, $user)) {
                return response()->json(['pesan' => 'Kode autentikator salah.', 'butuh_kode' => true], 401);
            }
        }
        RateLimiter::clear($key);
        $companies = $user->getTenants(filament()->getPanel('app'));
        $company = $companies->firstWhere('id', $data['perusahaan'] ?? 0) ?? $companies->first();
        if (! $company) {
            return response()->json(['pesan' => 'Akun ini belum punya akses ke perusahaan mana pun.'], 403);
        }

        return response()->json(['data' => $this->issue($user, $company, $data['perangkat'] ?? 'Ponsel')]);
    }

    protected function issue(User $user, Company $company, string $device): array
    {
        return Tenant::run($company, function () use ($user, $company, $device) {
            ApiToken::where('user_id', $user->id)->where('expires_at', '<', now()->subDay())->delete();
            $plain = 'pon_'.bin2hex(random_bytes(24));
            ApiToken::create(['user_id' => $user->id, 'name' => mb_substr('Aplikasi: '.$device, 0, 120), 'token' => hash('sha256', $plain), 'abilities' => ['tulis', 'ponsel'], 'expires_at' => now()->addDays(self::DAYS)]);

            return ['token' => $plain, 'pengguna' => $user->only('id', 'name', 'email'), 'perusahaan' => $company->only('id', 'name'),
                'pilihan' => $user->getTenants(filament()->getPanel('app'))->map(fn ($c) => $c->only('id', 'name'))->values()];
        });
    }

    protected function token(Request $request): ApiToken
    {
        return ApiToken::where('token', hash('sha256', (string) $request->bearerToken()))->firstOrFail();
    }

    /** Pindah perusahaan: token lama diganti token untuk perusahaan yang dipilih. */
    public function pindah(Request $request)
    {
        $company = Company::findOrFail($request->validate(['perusahaan' => 'required|integer'])['perusahaan']);
        abort_unless($request->user()->canAccessTenant($company), 403, 'Anda tidak punya akses ke perusahaan itu.');
        $old = $this->token($request);
        abort_unless(in_array('ponsel', $old->abilities ?? [], true), 403, 'Hanya untuk aplikasi.');
        $new = $this->issue($request->user(), $company, str_replace('Aplikasi: ', '', $old->name));
        $old->delete();

        return response()->json(['data' => $new]);
    }

    public function keluar(Request $request)
    {
        $t = $this->token($request);
        in_array('ponsel', $t->abilities ?? [], true) && $t->delete();

        return response()->json(['data' => true]);
    }

    protected function employee(): ?Employee
    {
        return Employee::with('shift')->where('user_id', auth()->id())->where('status', 'aktif')->first();
    }

    protected function me(): Employee
    {
        return $this->employee() ?? throw new BizException('Akun Anda belum dihubungkan ke data karyawan.');
    }

    protected function waiting()
    {
        return Approval::with('approvable')->where('status', 'menunggu')->latest('id')->limit(100)->get()->filter(fn ($a) => $a->approvable && ApprovalService::canDecide($a))->values();
    }

    public function beranda(Request $request)
    {
        $t = $this->token($request);
        in_array('ponsel', $t->abilities ?? [], true) && $t->update(['expires_at' => now()->addDays(self::DAYS)]);
        $sales = fn (string $from) => (float) Document::where('type', 'faktur_jual')->where('is_dp', false)->whereIn('status', ['terbuka', 'selesai'])->where('date', '>=', $from)->sum(DB::raw('(total - tax_total) * rate'));
        $open = fn (string $type) => (float) Document::where('type', $type)->where('status', 'terbuka')->sum(DB::raw('(total - paid) * rate'));
        $figures = [];
        if (Perm::can('penjualan')) {
            $figures[] = ['label' => 'Penjualan hari ini', 'nilai' => Rp::f($sales(now()->format('Y-m-d')))];
            $figures[] = ['label' => 'Penjualan bulan ini', 'nilai' => Rp::f($sales(now()->startOfMonth()->format('Y-m-d')))];
            $figures[] = ['label' => 'Piutang', 'nilai' => Rp::f($open('faktur_jual'))];
        }
        Perm::can('pembelian') && $figures[] = ['label' => 'Hutang', 'nilai' => Rp::f($open('faktur_beli'))];

        return response()->json(['data' => [
            'perusahaan' => Tenant::require()->only('id', 'name'), 'pengguna' => auth()->user()->only('id', 'name', 'email'), 'angka' => $figures, 'persetujuan' => $this->waiting()->count(),
            'menu' => ['kasir' => Perm::can('pos', 'buat'), 'stok' => Perm::can('persediaan') || Perm::can('penjualan'), 'absen' => $this->employee() !== null],
            'pengumuman' => Announcement::where('published_at', '<=', now())->latest('published_at')->limit(5)->get()->map(fn ($a) => ['judul' => $a->title, 'isi' => trim(html_entity_decode(strip_tags((string) $a->body)))]),
        ]]);
    }

    public function persetujuan()
    {
        return response()->json(['data' => $this->waiting()->map(fn ($a) => ['id' => $a->id, 'judul' => $a->approvable->label(), 'jenis' => class_basename($a->approvable_type), 'pihak' => $a->approvable->partner?->name ?? $a->approvable->employee?->name ?? '', 'nilai' => isset($a->approvable->total) ? Rp::f($a->approvable->total) : (isset($a->approvable->amount) ? Rp::f($a->approvable->amount) : ''), 'tanggal' => $a->created_at->format('d/m/Y')])]);
    }

    public function putuskan(Request $request, int $id)
    {
        $data = $request->validate(['setuju' => 'required|boolean', 'catatan' => 'nullable|string|max:500']);

        return $this->guard(function () use ($id, $data) {
            ApprovalService::decide(Approval::findOrFail($id), (bool) $data['setuju'], $data['catatan'] ?? null);

            return true;
        });
    }

    protected function day(?Attendance $a): ?array
    {
        return $a ? ['tanggal' => $a->date->format('Y-m-d'), 'masuk' => $a->check_in?->format('H:i'), 'pulang' => $a->check_out?->format('H:i'), 'status' => $a->status, 'terlambat' => (int) $a->late_minutes] : null;
    }

    public function absen()
    {
        return $this->guard(function () {
            $e = $this->me();

            return ['nama' => $e->name, 'shift' => $e->shift?->name, 'foto_wajib' => (bool) Tenant::setting('hr.selfie', false), 'lokasi_wajib' => ! empty(Tenant::setting('hr.office')['lat']),
                'hari_ini' => $this->day(Attendance::where('employee_id', $e->id)->where('date', now()->format('Y-m-d'))->first()), 'riwayat' => Attendance::where('employee_id', $e->id)->latest('date')->limit(14)->get()->map(fn ($a) => $this->day($a)),
                'sisa_cuti' => HrService::leaveBalance($e), 'jenis_cuti' => LeaveType::orderBy('name')->get(['id', 'name']),
                'cuti' => LeaveRequest::with('leaveType')->where('employee_id', $e->id)->latest('id')->limit(10)->get()->map(fn ($l) => ['jenis' => $l->leaveType?->name, 'mulai' => $l->starts_at->format('d/m/Y'), 'sampai' => $l->ends_at->format('d/m/Y'), 'status' => $l->status])];
        });
    }

    public function catatAbsen(Request $request)
    {
        $data = $request->validate(['lat' => 'nullable|numeric|between:-90,90', 'lng' => 'nullable|numeric|between:-180,180', 'akurasi' => 'nullable|numeric', 'palsu' => 'nullable|boolean', 'foto' => 'nullable|string|max:3000000']);

        return $this->guard(function () use ($data) {
            $e = $this->me();

            return $this->day(HrService::clock($e, isset($data['lat']) ? (float) $data['lat'] : null, isset($data['lng']) ? (float) $data['lng'] : null, 'ponsel', null, Photo::store($data['foto'] ?? null, 'absen'), isset($data['akurasi']) ? (float) $data['akurasi'] : null, (bool) ($data['palsu'] ?? false)));
        });
    }

    public function cuti(Request $request)
    {
        $data = $request->validate(['jenis' => ['required', Rule::exists('leave_types', 'id')->where('company_id', Tenant::id())], 'mulai' => 'required|date', 'sampai' => 'required|date|after_or_equal:mulai', 'alasan' => 'required|string|max:1000']);

        return $this->guard(fn () => ['hari' => HrService::requestLeave(['employee_id' => $this->me()->id, 'leave_type_id' => $data['jenis'], 'starts_at' => $data['mulai'], 'ends_at' => $data['sampai'], 'reason' => $data['alasan']])->days]);
    }

    public function stok(Request $request)
    {
        abort_unless(Perm::can('persediaan') || Perm::can('penjualan'), 403, 'Peran Anda tidak punya hak untuk ini.');
        $q = trim((string) $request->query('cari'));
        $rows = Product::with('unit')->where('is_active', true)->where('type', 'stok')->when($q !== '', fn ($x) => $x->where(fn ($x) => $x->whereLike('name', "%$q%")->orWhereLike('sku', "%$q%")->orWhere('barcode', $q)))->orderBy('name')->limit(60)->get();
        $by = DB::table('stock_balances as b')->join('warehouses as w', 'w.id', '=', 'b.warehouse_id')->whereIn('b.product_id', $rows->pluck('id'))->where('b.company_id', Tenant::id())->groupBy('b.product_id', 'w.name')->selectRaw('b.product_id, w.name, SUM(b.qty) as qty')->get()->groupBy('product_id');

        return response()->json(['data' => $rows->map(fn ($p) => ['id' => $p->id, 'sku' => $p->sku, 'nama' => $p->name, 'satuan' => $p->unit?->name, 'harga' => (float) $p->sale_price, 'stok' => (float) $p->qty_on_hand, 'gudang' => ($by[$p->id] ?? collect())->filter(fn ($b) => (float) $b->qty != 0)->map(fn ($b) => ['nama' => $b->name, 'stok' => (float) $b->qty])->values()])]);
    }

    protected function shift(?PosSession $s): ?array
    {
        return $s ? ['id' => $s->id, 'mesin' => $s->posRegister?->name, 'dibuka' => $s->opened_at->format('d/m/Y H:i'), 'kas_awal' => (float) $s->opening_cash] + PosService::summary($s) : null;
    }

    public function kasir()
    {
        Perm::authorize('pos', 'buat');

        return response()->json(['data' => [
            'shift' => $this->shift(PosService::current()?->load('posRegister')), 'mesin' => PosRegister::where('is_active', true)->get(['id', 'name']), 'cara' => PosService::METHODS,
            'harga_termasuk_pajak' => (bool) Tenant::setting('pos.tax_inclusive', false), 'diskon_maks' => (float) Tenant::setting('pos.max_discount', 100), 'pesan_struk' => Tenant::setting('pos.footer', 'Terima kasih atas kunjungan Anda'),
            'toko' => ['nama' => Tenant::require()->name, 'alamat' => trim(Tenant::require()->address.' '.Tenant::require()->city), 'telepon' => Tenant::require()->phone],
            'kategori' => ProductCategory::orderBy('name')->get(['id', 'name']), 'pelanggan' => Partner::where('is_customer', true)->where('is_blocked', false)->where('code', '!=', 'UMUM')->orderBy('name')->limit(3000)->get(['id', 'name', 'phone']),
        ]]);
    }

    /** Katalog untuk disimpan di perangkat. Harga satuan besar dan kode batangnya ikut. */
    public function katalog(Request $request)
    {
        Perm::authorize('pos', 'buat');
        $page = Product::with('unit', 'units.unit', 'tax')->where('is_active', true)->where('is_sold', true)->whereDoesntHave('children')->orderBy('id')->paginate(500, ['*'], 'halaman');

        return response()->json(['data' => $page->getCollection()->map(fn ($p) => [
            'id' => $p->id, 'sku' => (string) $p->sku, 'kode' => (string) $p->barcode, 'nama' => $p->name, 'kategori' => $p->category_id, 'satuan' => $p->unit_id, 'nama_satuan' => (string) $p->unit?->name, 'harga' => (float) $p->sale_price,
            'pajak' => $p->tax ? round($p->tax->rate / 100 * $p->tax->dpp_factor, 8) : 0, 'stok' => $p->type === 'stok' ? (float) $p->qty_on_hand : null, 'lacak' => $p->tracking,
            'lain' => $p->units->map(fn ($u) => ['satuan' => $u->unit_id, 'nama_satuan' => (string) $u->unit?->name, 'kode' => (string) $u->barcode, 'harga' => (float) ($u->price ?: $p->sale_price * $u->factor)])->values(),
        ]), 'halaman' => $page->currentPage(), 'jumlah_halaman' => $page->lastPage()]);
    }

    public function buka(Request $request)
    {
        $data = $request->validate(['mesin' => 'required|integer', 'kas' => 'required|numeric|min:0']);

        return $this->guard(fn () => $this->shift(PosService::open((int) $data['mesin'], (float) $data['kas'])));
    }

    public function tutup(Request $request)
    {
        $data = $request->validate(['kas' => 'required|numeric|min:0']);

        return $this->guard(function () use ($data) {
            $s = PosService::close(PosService::current() ?? throw new BizException('Tidak ada shift yang terbuka.'), (float) $data['kas']);

            return ['seharusnya' => (float) $s->expected_cash, 'dihitung' => (float) $s->closing_cash, 'selisih' => round($s->closing_cash - $s->expected_cash, 2)];
        });
    }

    protected const CART = ['baris' => 'required|array|min:1|max:300', 'baris.*.id' => 'required|integer', 'baris.*.qty' => 'required|numeric|gt:0', 'baris.*.satuan' => 'nullable|integer', 'baris.*.disk' => 'nullable|numeric|between:0,100', 'baris.*.harga' => 'nullable|numeric|min:0', 'baris.*.lot' => 'nullable|string|max:100', 'pelanggan' => 'nullable|integer', 'kode_promo' => 'nullable|string|max:50'];

    public function hitung(Request $request)
    {
        Perm::authorize('pos', 'buat');
        $data = $request->validate(self::CART);

        return $this->guard(fn () => PosService::quote($data['baris'], $data['kode_promo'] ?? null, $data['pelanggan'] ?? null));
    }

    /** Satu penjualan. "ref" dibuat perangkat, sehingga kiriman ulang tidak pernah menjadi transaksi kedua. */
    public function jual(Request $request)
    {
        $data = $request->validate(self::CART + ['ref' => 'required|string|min:16|max:80', 'luring' => 'nullable|boolean', 'waktu' => 'required_if:luring,true|nullable|date', 'bayar' => 'required|array|min:1|max:10', 'bayar.*.cara' => ['required', Rule::in(array_keys(PosService::METHODS))], 'bayar.*.jumlah' => 'required|numeric|min:0', 'bayar.*.ref' => 'nullable|string|max:100', 'catatan' => 'nullable|string|max:500']);
        $time = null;
        if (! empty($data['luring'])) {
            $time = Carbon::parse($data['waktu'])->setTimezone(config('app.timezone'));
            // Jam perangkat yang ngawur tidak boleh membuat transaksi bertanggal jauh ke belakang atau ke depan.
            if ($time > now()->addMinutes(10) || $time < now()->subDays(14)) {
                return response()->json(['pesan' => 'Tanggal di perangkat tidak wajar. Periksa jam ponsel.'], 422);
            }
        }

        return $this->guard(function () use ($data, $time) {
            $old = Document::where('client_ref', $data['ref'])->first();
            if ($old) {
                abort_unless((int) $old->user_id === (int) auth()->id() || Perm::can('pos', 'proses'), 403);

                return PosService::receipt($old);
            }

            return PosService::checkout(PosService::current() ?? throw new BizException('Buka shift dulu sebelum berjualan.'), $data['baris'], $data['bayar'], $data['pelanggan'] ?? null, $data['kode_promo'] ?? null, 0, $data['catatan'] ?? '', $data['ref'], $time);
        });
    }
}
