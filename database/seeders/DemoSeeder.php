<?php

namespace Database\Seeders;

use App\Exceptions\BizException;
use App\Models\Account;
use App\Models\Activity;
use App\Models\Announcement;
use App\Models\Applicant;
use App\Models\ApprovalRule;
use App\Models\Asset;
use App\Models\Attendance;
use App\Models\AttendanceDevice;
use App\Models\Automation;
use App\Models\Bom;
use App\Models\Branch;
use App\Models\Budget;
use App\Models\Campaign;
use App\Models\CashTransaction;
use App\Models\ChatRoom;
use App\Models\Contract;
use App\Models\CostCenter;
use App\Models\Course;
use App\Models\CurrencyRate;
use App\Models\Department;
use App\Models\Document;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\Holiday;
use App\Models\JobOpening;
use App\Models\KbArticle;
use App\Models\Lead;
use App\Models\LeadStage;
use App\Models\LeaveType;
use App\Models\Location;
use App\Models\Machine;
use App\Models\Partner;
use App\Models\PayrollRun;
use App\Models\Position;
use App\Models\PosRegister;
use App\Models\PosSession;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Project;
use App\Models\Promotion;
use App\Models\QualityPlan;
use App\Models\Rental;
use App\Models\RfqBid;
use App\Models\Role;
use App\Models\SalesTarget;
use App\Models\ServiceOrder;
use App\Models\Shift;
use App\Models\Subscription;
use App\Models\Task;
use App\Models\Tax;
use App\Models\Timesheet;
use App\Models\Training;
use App\Models\Unit;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleLog;
use App\Models\Warehouse;
use App\Models\WorkCenter;
use App\Services\AccountingService;
use App\Services\CompanySetup;
use App\Services\CourseService;
use App\Services\DocumentService;
use App\Services\HrService;
use App\Services\Ledger;
use App\Services\PaymentService;
use App\Services\PayrollService;
use App\Services\PosService;
use App\Services\ProductionService;
use App\Services\ProjectService;
use App\Services\PurchaseService;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Perusahaan contoh dengan transaksi enam bulan lewat jalur yang sama seperti dipakai pengguna. */
class DemoSeeder extends Seeder
{
    use DemoPerluasan;

    protected array $user = [];

    protected array $product = [];

    protected array $customer = [];

    protected array $vendor = [];

    protected array $staff = [];

    public function run(): void
    {
        if (User::where('email', 'pemilik@demo.test')->exists()) {
            $this->command?->info('Data contoh sudah ada.');

            return;
        }
        mt_srand(2026);
        $owner = User::create(['name' => 'Ayu Lestari', 'email' => 'pemilik@demo.test', 'password' => 'demo12345', 'is_active' => true]);
        $company = CompanySetup::create(['name' => 'Kopi Nusantara Jaya', 'legal_name' => 'PT Kopi Nusantara Jaya', 'npwp' => '0123456789012000', 'nitku' => '0123456789012000000000', 'address' => 'Jl. Raya Darmo 88', 'city' => 'Surabaya', 'phone' => '031 555 0188', 'email' => 'halo@kopinusantara.test'], $owner);
        CompanySetup::create(['name' => 'Kopi Nusantara Retail', 'parent_id' => $company->id, 'city' => 'Malang'], $owner);
        auth()->login($owner);
        Tenant::run($company, function () use ($company, $owner) {
            $this->user['pemilik'] = $owner;
            $company->saveSettings(['loyalty.spend_per_point' => 10000, 'loyalty.point_value' => 100, 'shop.open' => true, 'inbox.site.on' => true, 'shop.tagline' => 'Kopi segar dari petani Nusantara', 'shop.shipping' => 15000, 'pos.footer' => 'Terima kasih. Sampai jumpa lagi!']);
            Tenant::set($company->refresh());
            $this->people();
            $this->goods();
            $this->partners();
            $this->history();
            $this->running();
            $this->hr();
            $this->projects();
            $this->service();
            $this->crm();
            $this->together();
            $this->perluasan();
        });
        Tenant::set(null);
        auth()->logout();
    }

    protected function people(): void
    {
        $company = Tenant::require();
        foreach (['keuangan' => ['Bima Prasetyo', 'Keuangan'], 'sales' => ['Citra Dewi', 'Penjualan'], 'gudang' => ['Dedi Kurniawan', 'Gudang'], 'produksi' => ['Eka Saputra', 'Produksi'], 'hrd' => ['Fitri Handayani', 'HRD'], 'kasir' => ['Gilang Ramadhan', 'Kasir']] as $key => [$name, $role]) {
            $this->user[$key] = User::create(['name' => $name, 'email' => $key.'@demo.test', 'password' => 'demo12345', 'is_active' => true]);
            $company->users()->attach($this->user[$key]->id, ['role_id' => Role::where('name', $role)->value('id')]);
        }
        $dep = [];
        foreach (['Keuangan', 'Penjualan', 'Gudang', 'Produksi', 'SDM', 'Toko'] as $i => $n) {
            $cc = CostCenter::create(['code' => 'CC'.($i + 1), 'name' => $n]);
            $dep[$n] = Department::create(['code' => strtoupper(substr($n, 0, 3)), 'name' => $n, 'cost_center_id' => $cc->id]);
        }
        $shift = Shift::first();
        foreach ([
            ['keuangan', 'Bima Prasetyo', 'Keuangan', 'Kepala keuangan', 12000000, 'K/1', false], ['sales', 'Citra Dewi', 'Penjualan', 'Sales senior', 7500000, 'TK/0', true], ['gudang', 'Dedi Kurniawan', 'Gudang', 'Kepala gudang', 6500000, 'K/2', false],
            ['produksi', 'Eka Saputra', 'Produksi', 'Kepala produksi', 8500000, 'K/0', false], ['hrd', 'Fitri Handayani', 'SDM', 'Staf SDM', 7000000, 'TK/0', false], ['kasir', 'Gilang Ramadhan', 'Toko', 'Kasir', 5000000, 'TK/0', false],
            [null, 'Hendra Wijaya', 'Produksi', 'Operator sangrai', 5200000, 'K/1', false], [null, 'Indah Permata', 'Penjualan', 'Sales', 5500000, 'TK/0', true], [null, 'Joko Susilo', 'Gudang', 'Kurir', 5000000, 'K/3', false], ['pemilik', 'Ayu Lestari', 'Keuangan', 'Direktur', 18000000, 'K/2', false],
        ] as $i => [$u, $name, $d, $job, $wage, $ptkp, $sales]) {
            $this->staff[] = Employee::create(['name' => $name, 'user_id' => $u ? $this->user[$u]->id : null, 'department_id' => $dep[$d]->id, 'position_id' => Position::firstOrCreate(['name' => $job], ['department_id' => $dep[$d]->id])->id, 'shift_id' => $shift?->id, 'branch_id' => Branch::value('id'), 'gender' => in_array($i, [1, 4, 7, 9], true) ? 'P' : 'L', 'birth_date' => (1985 + $i).'-0'.(1 + $i % 9).'-15', 'ptkp' => $ptkp, 'joined_at' => now()->subMonths(10 + $i * 4)->format('Y-m-d'), 'contract_type' => $i > 6 && ! $u ? 'kontrak' : 'tetap', 'contract_ends_at' => $i > 6 && ! $u ? now()->addDays(18 + $i * 5)->format('Y-m-d') : null, 'base_salary' => $wage, 'allowance' => 500000, 'meal_per_day' => 25000, 'hourly_cost' => round($wage / 173), 'is_sales' => $sales, 'bank_name' => 'BCA', 'bank_number' => '0000000'.($i + 10), 'bank_holder' => $name, 'phone' => '0812000000'.($i + 10)]);
        }
    }

    protected function goods(): void
    {
        $cat = [];
        foreach (['Biji kopi', 'Kopi kemasan', 'Minuman', 'Peralatan', 'Kemasan', 'Jasa'] as $n) {
            $cat[$n] = ProductCategory::create(['name' => $n])->id;
        }
        $unit = Unit::pluck('id', 'code');
        $ppn = Tax::where('code', 'PPN')->value('id');
        foreach ([
            ['GRB-GAYO', 'Green bean Gayo', 'Biji kopi', 'KG', 0, 98000, 80, false, 'lot'], ['GRB-TORAJA', 'Green bean Toraja', 'Biji kopi', 'KG', 0, 112000, 60, false, 'lot'], ['GRB-ROBUSTA', 'Green bean Robusta Dampit', 'Biji kopi', 'KG', 0, 62000, 100, false, 'lot'],
            ['KMS-200', 'Kemasan aluminium 200 g', 'Kemasan', 'PCS', 0, 1800, 500, false, 'tidak'], ['KRT-20', 'Karton isi 20', 'Kemasan', 'PCS', 0, 6500, 50, false, 'tidak'],
            ['KOP-GAYO200', 'Kopi Gayo sangrai 200 g', 'Kopi kemasan', 'PCS', 78000, 0, 60, true, 'lot'], ['KOP-TOR200', 'Kopi Toraja sangrai 200 g', 'Kopi kemasan', 'PCS', 88000, 0, 60, true, 'lot'], ['KOP-HOUSE200', 'House blend 200 g', 'Kopi kemasan', 'PCS', 56000, 0, 80, true, 'lot'],
            ['ALT-V60', 'Dripper V60', 'Peralatan', 'PCS', 145000, 87000, 12, false, 'tidak'], ['ALT-GRIND', 'Grinder manual', 'Peralatan', 'PCS', 420000, 265000, 8, false, 'tidak'], ['ALT-KETEL', 'Ketel leher angsa 1 L', 'Peralatan', 'PCS', 385000, 240000, 8, false, 'tidak'], ['ALT-MESIN', 'Mesin espresso 1 grup', 'Peralatan', 'UNIT', 14500000, 10800000, 1, false, 'seri'],
            ['MNM-AMERICANO', 'Americano', 'Minuman', 'PCS', 22000, 0, 0, false, 'jasa'], ['MNM-LATTE', 'Caffe latte', 'Minuman', 'PCS', 30000, 0, 0, false, 'jasa'], ['JSA-LATIH', 'Pelatihan barista (per orang)', 'Jasa', 'UNIT', 1250000, 0, 0, false, 'jasa'], ['JSA-SERVIS', 'Servis mesin espresso', 'Jasa', 'JAM', 350000, 0, 0, false, 'jasa'],
        ] as $i => [$sku, $name, $c, $u, $sell, $cost, $min, $made, $track]) {
            $service = $track === 'jasa';
            $this->product[$sku] = Product::create(['sku' => $sku, 'barcode' => '899000100'.str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT), 'name' => $name, 'type' => $service ? 'jasa' : 'stok', 'category_id' => $cat[$c], 'unit_id' => $unit[$u], 'sale_price' => $sell, 'cost' => $cost, 'min_stock' => $min, 'reorder_qty' => $min * 2, 'lead_days' => 7, 'tracking' => $service ? 'tidak' : $track, 'tax_id' => $sell && $c !== 'Minuman' ? $ppn : null, 'purchase_tax_id' => $c === 'Peralatan' ? $ppn : null, 'is_sold' => $sell > 0, 'is_purchased' => ! $made && ! $service, 'is_manufactured' => $made, 'shop_visible' => $sell > 0 && ! in_array($c, ['Minuman', 'Jasa'], true), 'warranty_months' => $sku === 'ALT-MESIN' ? 12 : 0, 'qc_required' => $sku === 'GRB-GAYO']);
        }
        $this->product['KOP-GAYO200']->units()->create(['unit_id' => $unit['BOX'], 'factor' => 20, 'barcode' => '8990001009901', 'price' => 1480000]);
        $this->product['PKT-SEDUH'] = Product::create(['sku' => 'PKT-SEDUH', 'name' => 'Paket seduh pemula', 'type' => 'paket', 'category_id' => $cat['Peralatan'], 'unit_id' => $unit['SET'], 'sale_price' => 590000, 'tax_id' => $ppn, 'is_purchased' => false, 'shop_visible' => true]);
        foreach (['ALT-V60', 'ALT-GRIND', 'KOP-HOUSE200'] as $s) {
            $this->product['PKT-SEDUH']->kits()->create(['component_id' => $this->product[$s]->id, 'qty' => 1]);
        }
        foreach (['A-01', 'A-02', 'B-01', 'B-02', 'C-01'] as $r) {
            Location::create(['warehouse_id' => Warehouse::where('code', 'GU')->value('id'), 'code' => $r, 'zone' => $r[0]]);
        }
        $roast = WorkCenter::create(['code' => 'SGR', 'name' => 'Mesin sangrai', 'cost_per_hour' => 45000, 'overhead_per_hour' => 60000]);
        $pack = WorkCenter::create(['code' => 'KMS', 'name' => 'Pengemasan', 'cost_per_hour' => 30000, 'overhead_per_hour' => 10000]);
        foreach (['KOP-GAYO200' => [['GRB-GAYO', 11.8]], 'KOP-TOR200' => [['GRB-TORAJA', 11.8]], 'KOP-HOUSE200' => [['GRB-GAYO', 3.6], ['GRB-ROBUSTA', 8.3]]] as $sku => $beans) {
            $bom = Bom::create(['product_id' => $this->product[$sku]->id, 'qty' => 50]);
            foreach ([...$beans, ['KMS-200', 50]] as [$s, $q]) {
                $bom->lines()->create(['product_id' => $this->product[$s]->id, 'qty' => $q, 'scrap_pct' => $s === 'KMS-200' ? 2 : 0]);
            }
            $bom->operations()->create(['work_center_id' => $roast->id, 'name' => 'Sangrai', 'sequence' => 1, 'setup_minutes' => 15, 'minutes' => 1.2]);
            $bom->operations()->create(['work_center_id' => $pack->id, 'name' => 'Kemas dan segel', 'sequence' => 2, 'setup_minutes' => 5, 'minutes' => 0.8]);
        }
        QualityPlan::create(['name' => 'Periksa green bean masuk', 'product_id' => $this->product['GRB-GAYO']->id, 'stage' => 'masuk', 'parameters' => [['nama' => 'Kadar air (%)', 'min' => 10, 'max' => 12.5], ['nama' => 'Biji cacat per 300 g', 'min' => 0, 'max' => 11]]]);
        Machine::create(['code' => 'MSN-001', 'name' => 'Roaster 15 kg', 'work_center_id' => $roast->id, 'interval_days' => 60, 'last_service_at' => now()->subDays(55), 'next_service_at' => now()->addDays(5)]);
        Promotion::create(['name' => 'Akhir tahun 10%', 'code' => 'KOPI10', 'kind' => 'persen', 'category_id' => $cat['Kopi kemasan'], 'value' => 10, 'starts_at' => now()->startOfMonth(), 'ends_at' => now()->addMonth()]);
    }

    protected function partners(): void
    {
        $list = PriceList::create(['name' => 'Grosir kafe', 'percent' => -12]);
        $sales = collect($this->staff)->where('is_sales', true)->values();
        foreach ([['Kafe Senja', 'Surabaya', 30, 110000000], ['Kedai Pagi Hari', 'Malang', 14, 70000000], ['Hotel Bintang Laut', 'Denpasar', 30, 160000000], ['Toko Oleh-oleh Bahagia', 'Sidoarjo', 14, 80000000], ['PT Kantor Digital Maju', 'Jakarta', 30, 120000000], ['Resto Rasa Ibu', 'Gresik', 7, 60000000]] as $i => [$n, $city, $term, $limit]) {
            $this->customer[] = Partner::create(['name' => $n, 'city' => $city, 'address' => 'Jl. Contoh No. '.($i + 3), 'term_days' => $term, 'credit_limit' => $limit, 'price_list_id' => $i < 3 ? $list->id : null, 'salesperson_id' => $sales[$i % 2]->id, 'email' => 'pembelian'.$i.'@pelanggan.test', 'phone' => '08110000'.($i + 100), 'whatsapp' => '08110000'.($i + 100), 'group' => $i < 3 ? 'Kafe & hotel' : 'Umum', 'npwp' => '09000000000000'.($i + 10)]);
        }
        foreach ([['Koperasi Petani Gayo', 'Takengon', 14], ['CV Kemas Rapi', 'Surabaya', 30], ['PT Alat Kopi Indonesia', 'Jakarta', 30], ['Tani Dampit Sejahtera', 'Malang', 7]] as $i => [$n, $city, $term]) {
            $this->vendor[] = Partner::create(['name' => $n, 'city' => $city, 'is_customer' => false, 'is_vendor' => true, 'term_days' => $term, 'email' => 'jual'.$i.'@pemasok.test', 'phone' => '08120000'.($i + 100)]);
        }
        foreach (['GRB-GAYO' => 0, 'GRB-TORAJA' => 0, 'GRB-ROBUSTA' => 3, 'KMS-200' => 1, 'KRT-20' => 1, 'ALT-V60' => 2, 'ALT-GRIND' => 2, 'ALT-KETEL' => 2, 'ALT-MESIN' => 2] as $s => $v) {
            $this->product[$s]->update(['vendor_id' => $this->vendor[$v]->id]);
        }
        foreach (['USD' => 16350, 'SGD' => 12600] as $c => $r) {
            CurrencyRate::create(['currency' => $c, 'date' => now()->startOfMonth()->format('Y-m-d'), 'rate' => $r]);
        }
    }

    protected function doc(string $type, Partner $p, array $lines, Carbon $date, array $more = []): Document
    {
        return DocumentService::submit(DocumentService::create($type, $more + ['partner_id' => $p->id, 'date' => $date->format('Y-m-d')], array_map(fn ($l) => ['product_id' => $this->product[$l[0]]->id, 'qty' => $l[1]] + (isset($l[2]) ? ['price' => $l[2]] : []) + ($l[3] ?? []), $lines)));
    }

    /** Enam bulan transaksi, dijalankan berurutan supaya harga pokok dan stoknya wajar. */
    protected function history(): void
    {
        $bank = Ledger::account('bank')->id;
        $start = now()->startOfMonth()->subMonths(6);
        Ledger::post(['date' => $start, 'description' => 'Setoran modal awal'], [[$bank, 650000000, 0], ['kas', 25000000, 0], ['modal', 0, 675000000]]);
        foreach ([['Roaster 15 kg', 185000000, 96, '1501'], ['Mobil pengiriman', 210000000, 96, '1502']] as [$n, $cost, $life, $code]) {
            Asset::create(['name' => $n, 'category' => $code === '1502' ? 'Kendaraan' : 'Mesin', 'acquired_at' => $start, 'cost' => $cost, 'life_months' => $life, 'account_id' => Account::where('code', $code)->value('id'), 'accum_account_id' => Ledger::account('akum_susut')->id, 'expense_account_id' => Ledger::account('beban_susut')->id]);
            Ledger::post(['date' => $start, 'description' => 'Pembelian '.$n], [[Account::where('code', $code)->value('id'), $cost, 0], [$bank, 0, $cost]]);
        }
        $n = 0;
        for ($m = 0; $m <= 6; $m++) {
            $month = $start->copy()->addMonths($m);
            $grow = 1 + $m * 0.12 + ($m === 6 ? 0.1 : 0);
            $at = fn (int $d) => $month->copy()->addDays($d - 1);
            $past = fn (int $d) => $at($d)->lte(now());
            if ($past(2)) {
                // Pesan, terima, tagih, bayar.
                foreach ([[0, [['GRB-GAYO', round(300 * $grow), 98000 + $m * 800, ['lot_number' => 'GY'.$month->format('ym'), 'expired_at' => $month->copy()->addMonths(10)->format('Y-m-d')]], ['GRB-TORAJA', round(185 * $grow), 112000 + $m * 500, ['lot_number' => 'TR'.$month->format('ym'), 'expired_at' => $month->copy()->addMonths(10)->format('Y-m-d')]]]], [3, [['GRB-ROBUSTA', round(185 * $grow), 62000, ['lot_number' => 'RB'.$month->format('ym'), 'expired_at' => $month->copy()->addMonths(10)->format('Y-m-d')]]]], [1, [['KMS-200', round(2800 * $grow)], ['KRT-20', 60]]], [2, [['ALT-V60', 14], ['ALT-GRIND', 8], ['ALT-KETEL', 8]]]] as $j => [$v, $lines]) {
                    $po = $this->doc('pesanan_beli', $this->vendor[$v], $lines, $at(1 + $j % 2), ['due_date' => $at(4)->format('Y-m-d')]);
                    $gr = DocumentService::submit(DocumentService::convert($po, 'penerimaan', ['date' => $at(2)->format('Y-m-d')]));
                    $bill = DocumentService::submit(DocumentService::convert($gr, 'faktur_beli', ['date' => $at(2)->format('Y-m-d'), 'reference' => 'INV-'.$month->format('ym').'-'.$j]));
                    if ($m < 5 || ($m === 5 && $j < 2)) {
                        PaymentService::settle($bill, $bank, 'transfer', null, ['date' => min($at(24), now())->format('Y-m-d')]);
                    }
                }
                if ($m === 1) {
                    $this->doc('faktur_beli', $this->vendor[2], [['ALT-MESIN', 1, 10800000, ['lot_number' => 'ESP-240'.$m.'1']], ['ALT-MESIN', 1, 10800000, ['lot_number' => 'ESP-240'.$m.'2']]], $at(3), ['update_stock' => true]);
                }
            }
            foreach ([4 => 1, 12 => 0.8] as $d => $part) {
                if (! $past($d)) {
                    continue;
                }
                foreach (['KOP-GAYO200' => 450, 'KOP-TOR200' => 380, 'KOP-HOUSE200' => 520] as $sku => $q) {
                    $qty = max(50, round($q * $grow * $part / 50) * 50);
                    $order = ProductionService::create(['product_id' => $this->product[$sku]->id, 'qty' => $qty, 'planned_start' => $at($d)->format('Y-m-d'), 'bom_id' => Bom::where('product_id', $this->product[$sku]->id)->value('id'), 'warehouse_id' => Warehouse::where('code', 'GU')->value('id')]);
                    if (ProductionService::shortages($order)) {
                        $order->update(['status' => 'batal']);

                        continue;
                    }
                    ProductionService::start($order);
                    $order->productionOperations()->update(['status' => 'selesai', 'actual_minutes' => DB::raw('planned_minutes * 1.05'), 'qty_good' => $qty, 'started_at' => $at($d)->setTime(8, 0), 'finished_at' => $at($d)->setTime(15, 0)]);
                    ProductionService::finish($order->refresh(), $qty - 2, 2, substr($sku, 4, 3).$at($d)->format('ymd'), $at($d)->copy()->addMonths(9)->format('Y-m-d'), $at($d)->format('Y-m-d'), true);
                }
            }
            foreach ([5, 8, 11, 14, 17, 20, 23, 26] as $k => $d) {
                if (! $past($d)) {
                    continue;
                }
                $c = $this->customer[($k + $m) % 6];
                $lines = [[['KOP-GAYO200', 'KOP-TOR200', 'KOP-HOUSE200'][$k % 3], (int) round(mt_rand(170, 230) * $grow)], [['KOP-HOUSE200', 'KOP-GAYO200', 'KOP-TOR200'][$k % 3], (int) round(mt_rand(90, 130) * $grow)]];
                $k % 3 === 0 && $lines[] = [['ALT-V60', 'ALT-GRIND', 'ALT-KETEL'][$m % 3], mt_rand(5, 9)];
                try {
                    DB::beginTransaction();
                    $so = $this->doc('pesanan_jual', $c, $lines, $at($d), ['due_date' => $at($d)->addDays(3)->format('Y-m-d'), 'reference' => 'PO-'.(1000 + ++$n)]);
                    $sj = DocumentService::submit(DocumentService::convert($so, 'pengiriman', ['date' => $at($d)->format('Y-m-d')]));
                    $inv = DocumentService::submit(DocumentService::convert($sj, 'faktur_jual', ['date' => $at($d)->format('Y-m-d')]));
                    $pay = $inv->due_date->copy()->addDays(mt_rand(-3, 6));
                    if ($pay->lte(now()) && ! ($m === 5 && $k === 2)) {
                        PaymentService::settle($inv, $bank, 'transfer', null, ['date' => $pay->format('Y-m-d')]);
                    }
                    DB::commit();
                } catch (BizException) {
                    DB::rollBack();
                    // Limit kredit atau stok menolak pesanan ini, sama seperti di lapangan.
                }
            }
            foreach ([['6202', 'Listrik, air, internet', 3400000], ['6203', 'Sewa ruko', 8000000], ['6206', 'Iklan media sosial', 2200000]] as [$code, $text, $sum]) {
                if ($past(10)) {
                    $tx = CashTransaction::create(['type' => 'keluar', 'date' => $at(10)->format('Y-m-d'), 'account_id' => $bank, 'amount' => $sum + $m * 60000, 'description' => $text]);
                    $tx->lines()->create(['account_id' => Account::where('code', $code)->value('id'), 'amount' => $sum + $m * 60000, 'description' => $text]);
                    PaymentService::postCash($tx->refresh());
                }
            }
            if ($m < 6) {
                AccountingService::depreciate($month->format('Y-m'));
                $run = PayrollRun::create(['name' => 'Gaji '.$month->translatedFormat('F Y'), 'period' => $month->format('Y-m'), 'date' => $month->copy()->endOfMonth()->format('Y-m-d')]);
                PayrollService::calculate($run);
                PayrollService::post($run->refresh());
                PayrollService::pay($run->refresh(), $bank, $month->copy()->endOfMonth()->format('Y-m-d'));
            }
        }
        Budget::create(['name' => 'Anggaran pemasaran', 'year' => now()->year, 'account_id' => Account::where('code', '6206')->value('id'), 'months' => array_fill(1, 12, 2500000), 'total' => 30000000]);
    }

    /** Dokumen yang masih berjalan, supaya tiap daftar ada isinya. */
    protected function running(): void
    {
        $q = $this->doc('penawaran', $this->customer[4], [['ALT-MESIN', 1], ['JSA-LATIH', 4]], now()->subDays(2), ['due_date' => now()->addDays(12)->format('Y-m-d'), 'terms' => 'Harga berlaku 14 hari. Uang muka 30% saat pesan.']);
        $q->comments()->create(['user_id' => $this->user['sales']->id, 'body' => 'Pak Rudi minta demo mesin minggu depan.']);
        $this->doc('pesanan_jual', $this->customer[5], [['KOP-HOUSE200', 24], ['ALT-V60', 2]], now()->subDay(), ['due_date' => now()->addDays(2)->format('Y-m-d')]);
        DocumentService::create('faktur_jual', ['partner_id' => $this->customer[3]->id], [['product_id' => $this->product['KOP-GAYO200']->id, 'qty' => 10]]);
        $rfq = DocumentService::submit(DocumentService::create('rfq', ['due_date' => now()->addDays(10)->format('Y-m-d')], [['product_id' => $this->product['KMS-200']->id, 'qty' => 5000], ['product_id' => $this->product['KRT-20']->id, 'qty' => 200]]));
        PurchaseService::invite($rfq, [$this->vendor[1]->id, $this->vendor[2]->id]);
        foreach (RfqBid::where('document_id', $rfq->id)->get() as $i => $bid) {
            PurchaseService::submitBid($bid, $rfq->lines->mapWithKeys(fn ($l, $k) => [$l->id => $k === 0 ? 1750 + $i * 90 : 6300 - $i * 250])->all(), 5 + $i * 4, null);
        }
        ApprovalRule::create(['doc_type' => 'pesanan_beli', 'min_amount' => 25000000, 'role_id' => Role::where('name', 'Pemilik')->value('id')]);
        $this->doc('pesanan_beli', $this->vendor[2], [['ALT-MESIN', 3]], now()->subDay(), ['due_date' => now()->addDays(14)->format('Y-m-d')]);
        $order = ProductionService::create(['product_id' => $this->product['KOP-GAYO200']->id, 'qty' => 100, 'planned_start' => now()->format('Y-m-d'), 'bom_id' => Bom::where('product_id', $this->product['KOP-GAYO200']->id)->value('id'), 'warehouse_id' => Warehouse::where('code', 'GU')->value('id')]);
        ProductionService::schedule($order);
        if (! ProductionService::shortages($order)) {
            ProductionService::start($order->refresh());
        }
        // Satu shift kasir kemarin yang sudah ditutup.
        auth()->login($this->user['kasir']);
        $s = PosService::open(PosRegister::value('id'), 500000);
        foreach ([[['MNM-LATTE', 2], ['KOP-HOUSE200', 1]], [['MNM-AMERICANO', 3]], [['KOP-GAYO200', 2]]] as $i => $cart) {
            $cart = array_map(fn ($c) => ['id' => $this->product[$c[0]]->id, 'qty' => $c[1]], $cart);
            $total = PosService::quote($cart)['total'];
            PosService::checkout($s, $cart, [['cara' => $i === 1 ? 'qris' : 'tunai', 'jumlah' => $i === 1 ? $total : ceil($total / 50000) * 50000]]);
        }
        PosService::close(PosSession::find($s->id), PosService::summary($s)['laci']);
        auth()->login($this->user['pemilik']);
        Contract::create(['title' => 'Pasokan kopi Hotel Bintang Laut', 'partner_id' => $this->customer[2]->id, 'starts_at' => now()->subMonths(11), 'ends_at' => now()->addDays(20), 'value' => 180000000, 'status' => 'aktif', 'terms' => 'Pemasok mengirim kopi sesuai pesanan mingguan dengan harga grosir.']);
        $sub = Subscription::create(['name' => 'Langganan kopi kantor', 'partner_id' => $this->customer[4]->id, 'next_date' => now()->addDays(8)]);
        $sub->lines()->create(['product_id' => $this->product['KOP-HOUSE200']->id, 'qty' => 20, 'price' => 56000, 'tax_id' => Tax::where('code', 'PPN')->value('id')]);
        Automation::create(['name' => 'Tugas untuk penawaran baru', 'event' => 'documents.diposting', 'field' => 'type', 'operator' => '=', 'value' => 'penawaran', 'action' => 'aktivitas', 'params' => ['pesan' => 'Telepon {partner.name} soal {number}', 'hari' => 2]]);
    }

    protected function hr(): void
    {
        Holiday::firstOrCreate(['date' => now()->year.'-12-25'], ['name' => 'Hari Natal']);
        Holiday::firstOrCreate(['date' => (now()->year + 1).'-01-01'], ['name' => 'Tahun Baru']);
        for ($d = now()->subDays(12); $d < now()->startOfDay(); $d->addDay()) {
            if (! HrService::workingDays($d, $d)) {
                continue;
            }
            foreach ($this->staff as $i => $e) {
                $late = ($i + $d->day) % 9 === 0 ? mt_rand(12, 40) : 0;
                Attendance::create(['employee_id' => $e->id, 'date' => $d->format('Y-m-d'), 'check_in' => $d->copy()->setTime(8, $late ?: mt_rand(0, 8)), 'check_out' => $d->copy()->setTime(17, mt_rand(0, 25)), 'late_minutes' => $late, 'worked_minutes' => 480 - $late]);
            }
        }
        $next = now()->addWeek()->startOfWeek();
        HrService::requestLeave(['employee_id' => $this->staff[7]->id, 'leave_type_id' => LeaveType::where('name', 'Cuti tahunan')->value('id'), 'starts_at' => $next->format('Y-m-d'), 'ends_at' => $next->copy()->addDay()->format('Y-m-d'), 'reason' => 'Acara keluarga']);
        $loan = EmployeeLoan::create(['employee_id' => $this->staff[8]->id, 'date' => now()->subDays(10), 'amount' => 3000000, 'installment' => 500000]);
        HrService::disburseLoan($loan, Ledger::account('kas')->id);
        $job = JobOpening::create(['title' => 'Barista toko Surabaya', 'department_id' => Department::where('name', 'Toko')->value('id'), 'quota' => 2, 'location' => 'Surabaya', 'description' => "Menyeduh kopi dan melayani pelanggan.\n\nSyarat: ramah, teliti, siap bekerja akhir pekan."]);
        Applicant::create(['job_opening_id' => $job->id, 'name' => 'Karin Oktavia', 'email' => 'karin@pelamar.test', 'phone' => '081300000001', 'stage' => 'wawancara', 'rating' => 4, 'interview_at' => now()->addDays(3)->setTime(10, 0)]);
        Applicant::create(['job_opening_id' => $job->id, 'name' => 'Lukman Hakim', 'email' => 'lukman@pelamar.test', 'phone' => '081300000002', 'stage' => 'baru']);
        $t = Training::create(['name' => 'Keselamatan mesin sangrai', 'trainer' => 'Eka Saputra', 'date' => now()->addDays(9), 'location' => 'Pabrik']);
        $t->participants()->create(['employee_id' => $this->staff[6]->id]);
        Announcement::create(['title' => 'Libur akhir tahun', 'body' => 'Kantor tutup tanggal 25 Desember dan 1 Januari. Toko tetap buka.', 'published_at' => now()->subDay()->startOfDay(), 'user_id' => $this->user['hrd']->id]);
        SalesTarget::create(['employee_id' => $this->staff[1]->id, 'period' => now()->format('Y-m'), 'target' => 90000000, 'commission_pct' => 1.5, 'bonus' => 500000]);
        SalesTarget::create(['employee_id' => $this->staff[7]->id, 'period' => now()->format('Y-m'), 'target' => 80000000, 'commission_pct' => 1.5]);
    }

    protected function projects(): void
    {
        $p = Project::create(['name' => 'Bangun kedai kopi Hotel Bintang Laut', 'partner_id' => $this->customer[2]->id, 'manager_id' => $this->staff[3]->id, 'starts_at' => now()->subDays(35), 'ends_at' => now()->addDays(40), 'contract_value' => 165000000, 'budget' => 118000000, 'retention_pct' => 5]);
        foreach ([['Desain dan izin', 'subkon', 1, 'paket', 12000000], ['Bar dan kabinet', 'material', 1, 'paket', 48000000], ['Mesin dan alat', 'material', 1, 'paket', 38000000], ['Tenaga pasang', 'tenaga', 40, 'hari', 500000]] as [$d, $k, $q, $u, $price]) {
            $p->budgets()->create(['group' => ucfirst($k), 'description' => $d, 'kind' => $k, 'qty' => $q, 'unit' => $u, 'price' => $price, 'total' => $q * $price]);
        }
        foreach ([['Uang muka', 30, 0], ['Bar terpasang', 40, 50], ['Serah terima', 30, 100]] as $i => [$n, $pct, $need]) {
            $p->milestones()->create(['name' => $n, 'percent' => $pct, 'amount' => 165000000 * $pct / 100, 'due_date' => now()->addDays(-30 + $i * 32), 'progress_required' => $need]);
        }
        foreach ([['Gambar kerja', -35, -25, 100, 10, 'selesai', 3], ['Izin hotel', -28, -20, 100, 5, 'selesai', 1], ['Pesan bar dan kabinet', -20, -4, 100, 20, 'selesai', 3], ['Pasang instalasi air dan listrik', -6, 8, 55, 20, 'dikerjakan', 6], ['Pasang bar', 6, 20, 0, 25, 'rencana', 6], ['Pasang mesin dan uji', 20, 30, 0, 12, 'rencana', 3], ['Latih barista hotel', 30, 38, 0, 8, 'rencana', 1]] as [$t, $a, $b, $prog, $w, $st, $e]) {
            $task = Task::create(['project_id' => $p->id, 'title' => $t, 'starts_at' => now()->addDays($a), 'due_date' => now()->addDays($b), 'progress' => $prog, 'weight' => $w, 'status' => $st, 'employee_id' => $this->staff[$e]->id, 'done_at' => $st === 'selesai' ? now()->addDays($b) : null]);
            ProjectService::taskSaved($task);
        }
        DocumentService::submit(ProjectService::billMilestone($p->milestones()->orderBy('id')->first()));
        Timesheet::create(['employee_id' => $this->staff[3]->id, 'project_id' => $p->id, 'date' => now()->subDays(3), 'hours' => 6, 'description' => 'Pengawasan instalasi', 'rate' => 150000, 'cost' => 6 * $this->staff[3]->hourly_cost, 'status' => 'disetujui']);
    }

    protected function service(): void
    {
        $t = ProjectService::createTicket(['subject' => 'Mesin espresso bocor', 'description' => 'Ada air menetes di bawah grup setelah dipakai satu jam.', 'partner_id' => $this->customer[0]->id, 'contact_name' => 'Rina', 'priority' => 'tinggi', 'category' => 'Mesin', 'employee_id' => $this->staff[6]->id]);
        $t->comments()->create(['body' => 'Sudah kami matikan. Kapan teknisi bisa datang?', 'author_name' => 'Rina', 'is_public' => true]);
        ProjectService::createTicket(['subject' => 'Minta faktur pajak bulan lalu', 'description' => 'Mohon dikirim ke email pembelian.', 'partner_id' => $this->customer[4]->id, 'priority' => 'rendah', 'category' => 'Tagihan']);
        ServiceOrder::create(['partner_id' => $this->customer[0]->id, 'ticket_id' => $t->id, 'title' => 'Ganti seal grup mesin espresso', 'address' => 'Jl. Contoh No. 3, Surabaya', 'scheduled_at' => now()->addDay()->setTime(10, 0), 'employee_id' => $this->staff[6]->id, 'fee' => 350000]);
        KbArticle::create(['title' => 'Cara membersihkan mesin espresso', 'slug' => 'membersihkan-mesin-espresso', 'category' => 'Perawatan', 'body' => "Lakukan setiap hari setelah tutup.\n\n1. Buang ampas kopi.\n2. Bilas grup dengan air panas 10 detik.\n3. Lap steam wand selagi hangat."]);
        $v = Vehicle::create(['plate' => 'L 1234 KNJ', 'name' => 'Mobil boks', 'kind' => 'Mobil', 'employee_id' => $this->staff[8]->id, 'year' => 2023, 'odometer' => 41200, 'tax_due' => now()->addDays(16), 'kir_due' => now()->addDays(75), 'insurance_due' => now()->addMonths(5)]);
        foreach ([20, 13, 6] as $i => $d) {
            VehicleLog::create(['vehicle_id' => $v->id, 'kind' => 'bbm', 'date' => now()->subDays($d), 'odometer' => 40300 + $i * 420, 'liters' => 38 + $i, 'cost' => (38 + $i) * 10000]);
        }
        $r = Rental::create(['partner_id' => $this->customer[1]->id, 'starts_at' => now()->addDays(3), 'ends_at' => now()->addDays(6), 'deposit' => 1000000, 'penalty_per_day' => 200000]);
        $r->lines()->create(['description' => 'Mesin espresso sewa acara', 'qty' => 1, 'rate' => 450000]);
    }

    protected function crm(): void
    {
        $stage = LeadStage::orderBy('position')->pluck('id')->all();
        foreach ([['Pasokan kopi 12 cabang', 'Grup Kafe Metro', 240000000, 3, 'pameran'], ['Mesin kopi kantor', 'PT Data Prima', 32000000, 2, 'web'], ['Kopi suvenir pernikahan', 'Wedding Kencana', 9000000, 0, 'iklan'], ['Kopi kamar hotel', 'Hotel Pesona Alam', 86000000, 1, 'referensi'], ['Kerja sama bazar kampus', 'Universitas Harapan', 15000000, 0, 'iklan'], ['Langganan bulanan', 'Coworking Ruang Kita', 48000000, 4, 'referensi']] as $i => [$n, $co, $v, $s, $src]) {
            $l = Lead::create(['name' => $n, 'company_name' => $co, 'contact_name' => ['Rudi', 'Sinta', 'Tono', 'Umi', 'Vina', 'Wawan'][$i], 'expected_revenue' => $v, 'lead_stage_id' => $stage[$s], 'probability' => [10, 25, 50, 75, 100][$s], 'source' => $src, 'user_id' => $this->user['sales']->id, 'next_action_at' => now()->addDays($i - 1)->setTime(10, 0), 'closed_at' => $s === 4 ? now()->subDays(4) : null, 'phone' => '0815000000'.$i]);
            Activity::create(['subject_type' => Lead::class, 'subject_id' => $l->id, 'kind' => ['telepon', 'rapat', 'email'][$i % 3], 'title' => ['Telepon ', 'Rapat dengan ', 'Kirim harga ke '][$i % 3].$co, 'due_at' => now()->addDays($i - 1)->setTime(9 + $i, 0), 'user_id' => $i % 2 ? $this->user['pemilik']->id : $this->user['sales']->id]);
        }
        Campaign::create(['name' => 'Promo akhir tahun', 'channel' => 'email', 'segment' => 'semua', 'subject' => 'Diskon 10% kopi kemasan', 'message' => 'Halo {name}, pakai kode KOPI10 sampai akhir bulan.']);
    }

    /** Obrolan, kursus, dan mesin absensi. */
    protected function together(): void
    {
        $room = ChatRoom::create(['kind' => 'grup', 'name' => 'Produksi dan gudang', 'user_id' => $this->user['pemilik']->id, 'last_at' => now()]);
        foreach (['pemilik', 'gudang', 'produksi', 'sales'] as $who) {
            $room->members()->create(['user_id' => $this->user[$who]->id]);
        }
        foreach ([['sales', 'Pesanan Hotel Bintang Laut minta dikirim lebih pagi, bisa?'], ['gudang', 'Bisa. Barang sudah siap di rak A.'], ['produksi', 'Sangrai House Blend selesai jam 3 sore.']] as [$who, $text]) {
            $room->messages()->create(['company_id' => $room->company_id, 'user_id' => $this->user[$who]->id, 'body' => $text]);
        }
        $c = Course::create(['name' => 'Dasar keselamatan sangrai', 'category' => 'Keselamatan', 'description' => 'Wajib untuk tim produksi dan gudang.', 'pass_score' => 70]);
        $c->lessons()->create(['position' => 1, 'title' => 'Sebelum mesin dinyalakan', 'body' => "Pastikan cerobong bersih dan alat pemadam terisi.\n\n1. Periksa selang gas.\n2. Bersihkan penampung kulit ari.\n3. Nyalakan kipas buang sebelum pemantik."]);
        $c->lessons()->create(['position' => 2, 'title' => 'Bila terjadi api di drum', 'body' => "Jangan buka pintu drum.\n\nMatikan gas, biarkan drum berputar, lalu hubungi penanggung jawab."]);
        $c->questions()->create(['question' => 'Apa yang dinyalakan lebih dulu?', 'option_a' => 'Pemantik', 'option_b' => 'Kipas buang', 'option_c' => 'Pendingin', 'answer' => 'b']);
        $c->questions()->create(['question' => 'Apa yang dilakukan bila ada api di dalam drum?', 'option_a' => 'Matikan gas dan biarkan drum berputar', 'option_b' => 'Buka pintu drum', 'option_c' => 'Siram air', 'answer' => 'a']);
        CourseService::enroll($c, collect($this->staff)->take(6)->pluck('id')->all(), now()->addDays(14));
        // Pesanan yang barangnya sudah datang tetapi fakturnya belum dikirim pemasok, untuk mencoba portal pemasok.
        $po = $this->doc('pesanan_beli', $this->vendor[2], [['KRT-20', 200, 6300]], now()->subDays(4));
        DocumentService::submit(DocumentService::convert($po, 'penerimaan', [], [$po->lines()->value('id') => 120]));
        AttendanceDevice::create(['name' => 'Pintu pabrik', 'serial' => 'DEMO0001']);
    }
}
