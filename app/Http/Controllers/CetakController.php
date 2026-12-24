<?php

namespace App\Http\Controllers;

use App\Models\BaseModel;
use App\Models\BillingReceipt;
use App\Models\Company;
use App\Models\Contract;
use App\Models\DiningOrder;
use App\Models\DiningTable;
use App\Models\Document;
use App\Models\Payment;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\Picking;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\Shipment;
use App\Models\StockEntry;
use App\Models\StudioRecord;
use App\Models\Weighing;
use App\Services\DocumentService;
use App\Services\PosService;
use App\Services\StudioService;
use App\Support\Pdf;
use App\Support\Perm;
use App\Support\Tenant;
use Illuminate\Http\Request;

/** Semua cetakan. Perusahaannya dibaca dari datanya, lalu hak akses penggunanya diperiksa. */
class CetakController extends Controller
{
    protected function open(string $class, int|string $id, ?string $module): BaseModel
    {
        /** @var BaseModel $record */
        $record = $class::withoutGlobalScopes()->findOrFail((int) $id);
        $company = $record->company;
        abort_unless($company && request()->user()->canAccessTenant($company), 404);
        Tenant::set($company);
        $module && Perm::authorize($module);

        return $record;
    }

    protected function pdf(string $view, array $data, string $name, string $paper = 'a4', bool $official = false)
    {
        return Pdf::make($view, $data, $paper, official: $official)->stream($name);
    }

    public function dokumen(string $id)
    {
        $doc = $this->open(Document::class, $id, null);
        Perm::authorize(DocumentService::config($doc->type)['module']);

        return $this->pdf('cetak.dokumen', ['doc' => $doc->load('lines.product', 'lines.unit', 'lines.tax', 'partner', 'salesperson', 'warehouse')], $doc->number, official: true);
    }

    public function struk(string $id)
    {
        $doc = $this->open(Document::class, $id, null);
        abort_unless($doc->channel === 'pos' && (Perm::can('pos') || Perm::can('penjualan')), 403);

        return view('cetak.struk', ['s' => PosService::receipt($doc)]);
    }

    public function kuitansi(string $id)
    {
        $p = $this->open(Payment::class, $id, 'akuntansi');

        return $this->pdf('cetak.kuitansi', ['p' => $p->load('partner', 'account', 'allocations.document')], $p->number, 'a5', true);
    }

    public function tandaTerima(string $id)
    {
        $r = $this->open(BillingReceipt::class, $id, 'akuntansi');

        return $this->pdf('cetak.tanda-terima', ['r' => $r->load('partner'), 'docs' => Document::whereIn('id', $r->document_ids ?? [])->orderBy('date')->get()], $r->number);
    }

    public function stok(string $id)
    {
        $e = $this->open(StockEntry::class, $id, 'persediaan');

        return $this->pdf('cetak.stok', ['e' => $e->load('lines.product.unit', 'warehouse', 'toWarehouse')], $e->number);
    }

    public function gudang(string $id)
    {
        $t = $this->open(Picking::class, $id, 'persediaan');

        return $this->pdf('cetak.gudang', ['t' => $t->load('lines.product.unit', 'lines.location', 'document.partner', 'warehouse', 'assignee')], $t->number);
    }

    /** Kartu QR untuk satu meja atau semua meja. */
    public function meja(?string $id = null)
    {
        if ($id) {
            $tables = collect([$this->open(DiningTable::class, $id, 'pos')]);
        } else {
            $c = Company::where('slug', (string) request()->query('perusahaan'))->firstOrFail();
            abort_unless(request()->user()->canAccessTenant($c), 404);
            Tenant::set($c);
            Perm::authorize('pos');
            $tables = DiningTable::where('is_active', true)->orderBy('code')->get();
        }

        return view('cetak.meja', ['meja' => $tables]);
    }

    /** Tiket untuk ditempel di dapur. */
    public function dapur(string $id)
    {
        $o = $this->open(DiningOrder::class, $id, 'pos');

        return view('cetak.dapur', ['o' => $o->load('diningTable'), 'items' => $o->items()->with('kitchenStation')->whereIn('status', ['antre', 'dimasak'])->orderBy('kitchen_station_id')->orderBy('id')->get()]);
    }

    public function kiriman(string $id)
    {
        return view('cetak.kiriman', ['s' => $this->open(Shipment::class, $id, 'penjualan')->load('document')]);
    }

    public function timbang(string $id)
    {
        return view('cetak.timbang', ['w' => $this->open(Weighing::class, $id, 'persediaan')->load('partner', 'product', 'document')]);
    }

    public function spk(string $id)
    {
        $o = $this->open(ProductionOrder::class, $id, 'manufaktur');

        return $this->pdf('cetak.spk', ['o' => $o->load('product.unit', 'productionMaterials.product.unit', 'productionOperations.workCenter')], $o->number);
    }

    public function slip(string $id)
    {
        $s = $this->open(Payslip::class, $id, null)->load('employee.position', 'employee.department', 'payrollRun');
        // Karyawan hanya boleh membuka slip miliknya, dan hanya setelah gajinya diposting.
        abort_unless(Perm::can('penggajian') || ($s->employee?->user_id === auth()->id() && $s->payrollRun->status !== 'draft'), 403);

        return $this->pdf('cetak.slip', ['slips' => collect([$s])], 'slip-'.$s->payrollRun->period.'-'.$s->employee?->code);
    }

    public function slipSemua(string $id)
    {
        $run = $this->open(PayrollRun::class, $id, 'penggajian');
        $slips = $run->payslips()->with('employee.position', 'employee.department', 'payrollRun')->get()->sortBy('employee.name')->values();
        abort_if($slips->isEmpty(), 404);

        return $this->pdf('cetak.slip', ['slips' => $slips], 'slip-'.$run->period);
    }

    public function kontrak(string $id)
    {
        $k = $this->open(Contract::class, $id, 'dokumen');

        return $this->pdf('cetak.kontrak', ['k' => $k->load('partner', 'employee')], $k->number, official: true);
    }

    public function label(Request $request)
    {
        $ids = array_slice(array_filter(array_map('intval', explode(',', (string) $request->query('ids')))), 0, 200);
        abort_if(! $ids, 404);
        $this->open(Product::class, $ids[0], 'persediaan');

        return view('cetak.label', ['produk' => Product::whereIn('id', $ids)->get(), 'jumlah' => max(1, min(200, (int) $request->query('jumlah', 1)))]);
    }

    public function studio(int $id)
    {
        $r = StudioRecord::withoutGlobalScopes()->findOrFail($id);
        abort_unless($r->company && auth()->user()->canAccessTenant($r->company), 404);
        Tenant::set($r->company);
        abort_unless(StudioService::can($r->studioModule), 403);

        return $this->pdf('cetak.studio', ['m' => $r->studioModule, 'r' => $r], $r->number);
    }
}
