<?php

namespace App\Http\Controllers;

use App\Exceptions\BizException;
use App\Models\Account;
use App\Models\Document;
use App\Models\Employee;
use App\Models\Journal;
use App\Models\Lead;
use App\Models\LeadStage;
use App\Models\Partner;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Project;
use App\Models\StockBalance;
use App\Models\StudioModule;
use App\Models\StudioRecord;
use App\Models\Ticket;
use App\Services\DocumentService;
use App\Services\PaymentService;
use App\Services\ProjectService;
use App\Services\StudioService;
use App\Support\Perm;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** REST API v1. Hak aksesnya sama dengan peran pemilik token. */
class ApiController extends Controller
{
    /** nama => [model, modul, kolom keluar, kolom cari, aturan tulis] */
    protected function map(): array
    {
        $own = fn (string $table) => Rule::exists($table, 'id')->where('company_id', Tenant::id());

        return [
            'produk' => [Product::class, 'persediaan', ['id', 'sku', 'barcode', 'name', 'type', 'category_id', 'unit_id', 'sale_price', 'cost', 'qty_on_hand', 'min_stock', 'is_active', 'updated_at'], ['name', 'sku', 'barcode'],
                ['name' => 'required|string|max:255', 'sku' => 'nullable|string|max:100', 'barcode' => 'nullable|string|max:100', 'type' => 'nullable|in:stok,jasa,paket', 'category_id' => ['nullable', $own('product_categories')], 'unit_id' => ['nullable', $own('units')], 'tax_id' => ['nullable', $own('taxes')], 'sale_price' => 'nullable|numeric|min:0', 'min_stock' => 'nullable|numeric|min:0', 'description' => 'nullable|string', 'is_active' => 'nullable|boolean']],
            'mitra' => [Partner::class, 'penjualan', ['id', 'code', 'name', 'kind', 'is_customer', 'is_vendor', 'email', 'phone', 'whatsapp', 'address', 'city', 'npwp', 'term_days', 'points', 'updated_at'], ['name', 'code', 'email', 'phone'],
                ['name' => 'required|string|max:255', 'kind' => 'nullable|in:perusahaan,perorangan', 'is_customer' => 'nullable|boolean', 'is_vendor' => 'nullable|boolean', 'email' => 'nullable|email', 'phone' => 'nullable|string|max:50', 'whatsapp' => 'nullable|string|max:50', 'address' => 'nullable|string', 'city' => 'nullable|string|max:100', 'npwp' => 'nullable|string|max:30', 'term_days' => 'nullable|integer|min:0']],
            'prospek' => [Lead::class, 'crm', ['id', 'name', 'company_name', 'contact_name', 'email', 'phone', 'source', 'lead_stage_id', 'expected_revenue', 'probability', 'closed_at', 'updated_at'], ['name', 'company_name', 'contact_name', 'email'],
                ['name' => 'required|string|max:255', 'company_name' => 'nullable|string|max:255', 'contact_name' => 'nullable|string|max:255', 'email' => 'nullable|email', 'phone' => 'nullable|string|max:50', 'source' => 'nullable|string|max:100', 'expected_revenue' => 'nullable|numeric|min:0', 'lead_stage_id' => ['nullable', $own('lead_stages')], 'notes' => 'nullable|string']],
            'tiket' => [Ticket::class, 'layanan', ['id', 'number', 'subject', 'description', 'partner_id', 'priority', 'status', 'employee_id', 'sla_due_at', 'resolved_at', 'updated_at'], ['number', 'subject'],
                ['subject' => 'required|string|max:200', 'description' => 'nullable|string', 'partner_id' => ['nullable', $own('partners')], 'contact_name' => 'nullable|string|max:100', 'contact_email' => 'nullable|email', 'priority' => 'nullable|in:rendah,sedang,tinggi,mendesak', 'category' => 'nullable|string|max:100']],
            'proyek' => [Project::class, 'proyek', ['id', 'code', 'name', 'partner_id', 'starts_at', 'ends_at', 'contract_value', 'budget', 'progress', 'status', 'updated_at'], ['name', 'code'], null],
            'karyawan' => [Employee::class, 'sdm', ['id', 'code', 'name', 'email', 'phone', 'department_id', 'position_id', 'joined_at', 'status', 'updated_at'], ['name', 'code'], null],
            'akun' => [Account::class, 'akuntansi', ['id', 'code', 'name', 'type', 'subtype', 'is_group', 'is_active'], ['name', 'code'], null],
            'jurnal' => [Journal::class, 'akuntansi', ['id', 'number', 'date', 'type', 'description', 'status', 'updated_at'], ['number', 'description'], null],
            'pembayaran' => [Payment::class, 'akuntansi', ['id', 'number', 'type', 'date', 'partner_id', 'account_id', 'method', 'currency', 'amount', 'status', 'reference', 'updated_at'], ['number', 'reference'], null],
        ];
    }

    protected function entry(string $name, string $action): array
    {
        $e = $this->map()[$name] ?? abort(404, 'Sumber data tidak dikenal.');
        // Mitra dipakai bersama oleh penjualan dan pembelian.
        abort_unless(Perm::can($e[1], $action) || ($name === 'mitra' && Perm::can('pembelian', $action)), 403, 'Peran Anda tidak punya hak untuk ini.');

        return $e;
    }

    protected function page($query, Request $request, array $columns, array $search)
    {
        $q = (string) $request->query('cari');
        $query->when($q !== '', fn ($x) => $x->where(fn ($x) => collect($search)->each(fn ($c) => $x->orWhereLike($c, '%'.$q.'%'))))
            ->when($request->query('sejak'), fn ($x, $v) => $x->where('updated_at', '>=', date('Y-m-d H:i:s', strtotime((string) $v) ?: 0)));
        $page = $query->orderBy('id')->paginate(min(200, max(1, (int) $request->query('per', 50))), ['*'], 'halaman');

        return response()->json(['data' => $page->getCollection()->map(fn ($r) => $r->only($columns)), 'halaman' => $page->currentPage(), 'jumlah_halaman' => $page->lastPage(), 'jumlah' => $page->total()]);
    }

    public function index(Request $request, string $name)
    {
        [$class, , $columns, $search] = $this->entry($name, 'lihat');

        return $this->page($class::query(), $request, $columns, $search);
    }

    public function show(string $name, int $id)
    {
        [$class, , $columns] = $this->entry($name, 'lihat');
        $r = $class::findOrFail($id);
        $out = $r->only($columns);
        if ($r instanceof Journal) {
            $out['baris'] = $r->lines()->with('account')->get()->map(fn ($l) => ['akun' => $l->account?->code, 'debit' => $l->debit, 'kredit' => $l->credit, 'keterangan' => $l->description]);
        }

        return response()->json(['data' => $out]);
    }

    public function store(Request $request, string $name)
    {
        [$class, , $columns, , $rules] = $this->entry($name, 'buat');
        abort_unless($rules !== null, 405, 'Data ini hanya bisa dibaca.');
        $data = $request->validate($rules);
        $r = $class === Ticket::class ? ProjectService::createTicket(['channel' => 'api'] + $data) : $class::create($data + ($class === Lead::class ? ['lead_stage_id' => LeadStage::orderBy('position')->value('id')] : []));

        return response()->json(['data' => $r->refresh()->only($columns)], 201);
    }

    public function update(Request $request, string $name, int $id)
    {
        [$class, , $columns, , $rules] = $this->entry($name, 'ubah');
        abort_unless($rules !== null, 405, 'Data ini hanya bisa dibaca.');
        $r = $class::findOrFail($id);
        $r->update($request->validate(array_map(fn ($x) => is_array($x) ? ['sometimes', ...$x] : 'sometimes|'.$x, $rules)));

        return response()->json(['data' => $r->refresh()->only($columns)]);
    }

    public function stock(Request $request)
    {
        abort_unless(Perm::can('persediaan'), 403);
        $rows = StockBalance::with('product:id,sku,name', 'warehouse:id,code,name', 'lot:id,number,expired_at')->when($request->query('produk'), fn ($q, $id) => $q->where('product_id', (int) $id))->when($request->query('gudang'), fn ($q, $id) => $q->where('warehouse_id', (int) $id))->where('qty', '!=', 0)->orderBy('id')->paginate(200, ['*'], 'halaman');

        return response()->json(['data' => $rows->getCollection()->map(fn ($b) => ['product_id' => $b->product_id, 'sku' => $b->product?->sku, 'nama' => $b->product?->name, 'gudang' => $b->warehouse?->code, 'lot' => $b->lot?->number, 'kedaluwarsa' => $b->lot?->expired_at?->format('Y-m-d'), 'qty' => (float) $b->qty]), 'halaman' => $rows->currentPage(), 'jumlah_halaman' => $rows->lastPage()]);
    }

    protected function type(string $type, string $action): string
    {
        abort_unless(isset(config('erp.documents')[$type]), 404, 'Jenis dokumen tidak dikenal.');
        abort_unless(Perm::can(DocumentService::config($type)['module'], $action), 403, 'Peran Anda tidak punya hak untuk ini.');

        return $type;
    }

    protected const DOC = ['id', 'type', 'number', 'date', 'due_date', 'partner_id', 'warehouse_id', 'currency', 'rate', 'status', 'subtotal', 'discount_total', 'tax_total', 'shipping', 'total', 'paid', 'reference', 'channel', 'updated_at'];

    protected function doc(Document $d, int $code = 200)
    {
        return response()->json(['data' => $d->only(self::DOC) + ['tautan' => route('dokumen.publik', $d->token), 'baris' => $d->lines()->get(['id', 'product_id', 'description', 'qty', 'unit_id', 'price', 'discount', 'tax_id', 'tax_amount', 'subtotal', 'total', 'qty_done', 'qty_billed'])]], $code);
    }

    public function documents(Request $request, string $type)
    {
        return $this->page(Document::where('type', $this->type($type, 'lihat'))->when($request->query('status'), fn ($q, $s) => $q->where('status', (string) $s)), $request, self::DOC, ['number', 'reference']);
    }

    public function document(string $type, int $id)
    {
        return $this->doc(Document::where('type', $this->type($type, 'lihat'))->findOrFail($id));
    }

    public function createDocument(Request $request, string $type)
    {
        $this->type($type, 'buat');
        $company = Tenant::id();
        $own = fn (string $table) => Rule::exists($table, 'id')->where('company_id', $company);
        $data = $request->validate([
            'partner_id' => ['nullable', $own('partners')], 'warehouse_id' => ['nullable', $own('warehouses')], 'branch_id' => ['nullable', $own('branches')], 'project_id' => ['nullable', $own('projects')], 'date' => 'nullable|date', 'due_date' => 'nullable|date', 'reference' => 'nullable|string|max:100', 'notes' => 'nullable|string|max:5000', 'ship_address' => 'nullable|string|max:1000', 'discount_amount' => 'nullable|numeric|min:0', 'shipping' => 'nullable|numeric|min:0', 'tax_inclusive' => 'nullable|boolean', 'update_stock' => 'nullable|boolean',
            'lines' => 'required|array|min:1|max:500', 'lines.*.product_id' => ['nullable', $own('products')], 'lines.*.description' => 'required_without:lines.*.product_id|nullable|string|max:500', 'lines.*.qty' => 'required|numeric|gt:0', 'lines.*.price' => 'nullable|numeric|min:0', 'lines.*.discount' => 'nullable|numeric|between:0,100', 'lines.*.unit_id' => ['nullable', $own('units')], 'lines.*.tax_id' => ['nullable', $own('taxes')], 'lines.*.lot_number' => 'nullable|string|max:100', 'posting' => 'nullable|boolean',
        ]);
        // Referensi yang sama dianggap kiriman ulang, bukan pesanan baru.
        if (! empty($data['reference']) && $old = Document::where('type', $type)->where('channel', 'api')->where('reference', $data['reference'])->first()) {
            return $this->doc($old);
        }
        $post = ! empty($data['posting']);
        $post && $this->type($type, 'proses');
        try {
            $doc = DB::transaction(function () use ($type, $data, $post) {
                $doc = DocumentService::create($type, ['channel' => 'api'] + collect($data)->except('lines', 'posting')->filter(fn ($v) => $v !== null)->all(), array_map(fn ($l) => array_filter($l, fn ($v) => $v !== null), $data['lines']));

                return $post ? DocumentService::submit($doc) : $doc;
            });
        } catch (BizException $e) {
            return response()->json(['pesan' => $e->getMessage()], 422);
        }

        return $this->doc($doc->refresh(), 201);
    }

    public function pay(Request $request)
    {
        abort_unless(Perm::can('akuntansi', 'proses'), 403);
        $company = Tenant::id();
        $data = $request->validate(['document_id' => ['required', Rule::exists('documents', 'id')->where('company_id', $company)], 'account_id' => ['required', Rule::exists('accounts', 'id')->where('company_id', $company)], 'amount' => 'nullable|numeric|gt:0', 'method' => 'nullable|in:'.implode(',', array_keys(PaymentService::METHODS)), 'date' => 'nullable|date', 'reference' => 'nullable|string|max:100']);
        $doc = Document::findOrFail($data['document_id']);
        try {
            if (! in_array($doc->type, ['faktur_jual', 'faktur_beli'], true) || $doc->status !== 'terbuka') {
                throw new BizException('Faktur ini tidak punya sisa tagihan.');
            }
            $p = PaymentService::settle($doc, (int) $data['account_id'], $data['method'] ?? 'transfer', isset($data['amount']) ? (float) $data['amount'] : null, array_filter(['date' => $data['date'] ?? null, 'reference' => $data['reference'] ?? null]));
        } catch (BizException $e) {
            return response()->json(['pesan' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $p->only(['id', 'number', 'amount', 'status']), 'sisa' => round($doc->refresh()->total - $doc->paid, 2)], 201);
    }

    protected function studio(string $slug, string $what = 'lihat'): StudioModule
    {
        $m = StudioModule::where('slug', $slug)->where('is_active', true)->firstOrFail();
        abort_unless(StudioService::can($m, $what), 403, 'Peran Anda tidak punya hak untuk ini.');

        return $m;
    }

    public function studioList()
    {
        return response()->json(['data' => StudioService::mine()->map(fn ($m) => ['slug' => $m->slug, 'nama' => $m->name, 'kolom' => collect($m->fields)->map(fn ($f) => collect($f)->only(['key', 'label', 'jenis', 'wajib', 'pilihan', 'kolom'])->all())->all(), 'tahap' => array_column($m->statuses ?? [], 'nama')])]);
    }

    protected const STUDIO = ['id', 'number', 'title', 'status', 'data', 'created_at', 'updated_at'];

    public function studioIndex(Request $request, string $slug)
    {
        return $this->page(StudioRecord::where('studio_module_id', $this->studio($slug)->id)->when($request->query('tahap'), fn ($q, $v) => $q->where('status', (string) $v)), $request, self::STUDIO, ['search']);
    }

    public function studioShow(string $slug, int $id)
    {
        return response()->json(['data' => StudioRecord::where('studio_module_id', $this->studio($slug)->id)->findOrFail($id)->only(self::STUDIO)]);
    }

    /** Isi permintaan: {"data": {kode_kolom: nilai}, "tahap": "..."} */
    public function studioSave(Request $request, string $slug, ?int $id = null)
    {
        $m = $this->studio($slug, 'ubah');
        $in = $request->validate(['data' => 'nullable|array', 'tahap' => 'nullable|string|max:40']);
        $r = $id ? StudioRecord::where('studio_module_id', $m->id)->findOrFail($id) : null;
        try {
            $r = DB::transaction(function () use ($m, $in, $r) {
                $r = $r && ! isset($in['data']) ? $r : StudioService::save($m, $in['data'] ?? [], $r, 'api');
                isset($in['tahap']) && $in['tahap'] !== $r->status && StudioService::move($m, $r, $in['tahap']);

                return $r;
            });
        } catch (BizException $e) {
            return response()->json(['pesan' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $r->refresh()->only(self::STUDIO)], $id ? 200 : 201);
    }
}
