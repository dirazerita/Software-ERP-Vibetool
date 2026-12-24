<?php

namespace Tests\Feature;

use App\Exceptions\BizException;
use App\Jobs\SendWebhook;
use App\Models\Automation;
use App\Models\Bom;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\EngineeringChange;
use App\Models\LeaveType;
use App\Models\MrpSuggestion;
use App\Models\OvertimeRequest;
use App\Models\PayrollRun;
use App\Models\Project;
use App\Models\QualityCheck;
use App\Models\Rental;
use App\Models\ServiceOrder;
use App\Models\Shift;
use App\Models\Task;
use App\Models\Timesheet;
use App\Models\Warehouse;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Models\WorkCenter;
use App\Services\DocumentService;
use App\Services\ForecastService;
use App\Services\HrService;
use App\Services\PayrollService;
use App\Services\Pph21;
use App\Services\ProductionService;
use App\Services\ProjectService;
use App\Services\StockService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\ErpTestCase;

class OperationsTest extends ErpTestCase
{
    protected function bom(array $line = []): array
    {
        $kayu = $this->product(['name' => 'Kayu']);
        $meja = $this->product(['name' => 'Meja', 'is_manufactured' => true]);
        $wc = WorkCenter::create(['code' => 'POT', 'name' => 'Potong', 'cost_per_hour' => 60000, 'overhead_per_hour' => 30000]);
        $bom = Bom::create(['product_id' => $meja->id, 'qty' => 1]);
        $bom->lines()->create($line + ['product_id' => $kayu->id, 'qty' => 2, 'scrap_pct' => 0]);
        $bom->operations()->create(['work_center_id' => $wc->id, 'name' => 'Potong', 'minutes' => 30]);

        return [$kayu, $meja, $bom, $wc];
    }

    public function test_produksi_menghitung_biaya_dan_stok(): void
    {
        [$kayu, $meja] = $this->bom();
        $this->stock($kayu, 100, 10000);
        $o = ProductionService::create(['product_id' => $meja->id, 'qty' => 10]);
        $this->assertSame('direncanakan', $o->status);
        $this->assertSame([], ProductionService::shortages($o));
        ProductionService::start($o);
        ProductionService::finish($o, 4);
        $this->assertSame('berjalan', $o->refresh()->status);
        $this->assertEquals(92, $kayu->refresh()->qty_on_hand);
        ProductionService::finish($o, 5, 1);
        $o->refresh();
        $this->assertSame('selesai', $o->status);
        $this->assertEquals(80, $kayu->refresh()->qty_on_hand);
        $this->assertEquals(9, $meja->refresh()->qty_on_hand);
        // bahan 20x10.000 + 5 jam x (60.000 + 30.000)
        $this->assertEquals(650000, $o->material_cost + $o->labor_cost + $o->overhead_cost);
        $this->assertEquals(650000, $meja->stock_value);
        $this->assertBooksOk();
    }

    public function test_mrp_bertingkat_dan_penerimaan_usulan(): void
    {
        [$kayu, $meja] = $this->bom();
        $set = $this->product(['name' => 'Set meja', 'is_manufactured' => true]);
        $b = Bom::create(['product_id' => $set->id, 'qty' => 1]);
        $b->lines()->create(['product_id' => $meja->id, 'qty' => 2]);
        $b->lines()->create(['product_id' => $kayu->id, 'qty' => 1]);
        $this->stock($kayu, 5, 1000);
        $this->doc('pesanan_jual', $this->customer(), [['product_id' => $set->id, 'qty' => 3]]);
        $this->assertSame(3, ProductionService::mrp());
        $q = fn ($p) => MrpSuggestion::where('product_id', $p->id)->first();
        $this->assertEquals([3, 'produksi'], [$q($set)->qty, $q($set)->kind]);
        $this->assertEquals([6, 'produksi'], [$q($meja)->qty, $q($meja)->kind]);
        $this->assertEquals([10, 'beli'], [$q($kayu)->qty, $q($kayu)->kind]); // 3 + 12 - 5
        $r = ProductionService::accept(MrpSuggestion::all());
        $this->assertSame(2, $r['produksi']);
        $this->assertEquals(10, $r['permintaan']->lines->first()->qty);
        $this->assertSame(1, ProductionService::mrp(), 'Tinggal kayu yang belum dipesan');
    }

    public function test_bom_melingkar_ditolak(): void
    {
        [$kayu, $meja] = $this->bom();
        $kayu->update(['is_manufactured' => true]);
        $loop = Bom::create(['product_id' => $kayu->id, 'qty' => 1]);
        $loop->lines()->create(['product_id' => $meja->id, 'qty' => 1]);
        $this->expectException(BizException::class);
        ProductionService::cost($loop);
    }

    public function test_perubahan_rekayasa_membuat_versi_baru(): void
    {
        [$kayu, $meja, $bom] = $this->bom();
        $c = EngineeringChange::create(['bom_id' => $bom->id, 'title' => 'Hemat kayu', 'status' => 'disetujui', 'changes' => [['aksi' => 'ubah', 'product_id' => $kayu->id, 'qty' => 1.5]]]);
        $new = ProductionService::applyChange($c);
        $this->assertSame(2, (int) $new->version);
        $this->assertEquals(1.5, $new->lines()->first()->qty);
        $this->assertEquals(2, $bom->lines()->first()->qty);
        $this->assertSame($new->id, ProductionService::activeBom($meja->id)->id);
    }

    public function test_mutu_gagal_pindah_ke_gudang_reject(): void
    {
        $p = $this->product(['qc_required' => true]);
        $po = $this->doc('pesanan_beli', $this->vendor(), [['product_id' => $p->id, 'qty' => 10, 'price' => 100, 'tax_id' => null]]);
        DocumentService::submit(DocumentService::convert($po, 'penerimaan'));
        $check = QualityCheck::first();
        ProductionService::decideQuality($check, 3, 'reject');
        $this->assertSame('sebagian', $check->refresh()->status);
        $this->assertEquals(3, StockService::onHand($p->id, Warehouse::where('kind', 'reject')->value('id')));
        $this->assertBooksOk();
    }

    protected function employee(array $a = []): Employee
    {
        return Employee::create($a + ['name' => 'Budi', 'joined_at' => '2020-01-01', 'base_salary' => 10000000, 'ptkp' => 'K/0', 'shift_id' => Shift::value('id')]);
    }

    public function test_pph21_ter_dan_setahun(): void
    {
        $this->assertEquals(['category' => 'A', 'rate' => 2.0, 'tax' => 200000], Pph21::monthly('K/0', 10000000));
        $this->assertEquals(1.5, Pph21::terRate('B', 10000000));
        $this->assertEquals(1.5, Pph21::terRate('C', 10000000));
        $this->assertEquals(34, Pph21::terRate('A', 2000000000));
        // 120 jt - 6 jt - 2,4 jt - PTKP 58,5 jt = 53,1 jt x 5%
        $this->assertEquals(2655000, Pph21::annual('K/0', 120000000, 2400000));
        $this->assertEquals(3000000 + 28500000 + 12500000, Pph21::progressive(300000000));
    }

    public function test_gaji_bulanan_kasbon_lembur_dan_jurnal(): void
    {
        $e = $this->employee();
        $loan = EmployeeLoan::create(['employee_id' => $e->id, 'date' => '2026-05-01', 'amount' => 1000000, 'installment' => 400000]);
        HrService::disburseLoan($loan, $this->cash()->id);
        $o = OvertimeRequest::create(['employee_id' => $e->id, 'date' => '2026-05-04', 'hours' => 3]);
        HrService::approveOvertime($o);
        $this->assertEquals(round(10000000 / 173 * 5.5), $o->refresh()->amount);
        $run = PayrollService::calculate(PayrollRun::create(['name' => 'Gaji Mei', 'period' => '2026-05', 'date' => '2026-05-31']));
        $s = $run->payslips->first();
        $this->assertEquals(200000 + 100000 + 100000, $s->bpjs_employee);
        $this->assertEquals(370000 + 200000 + 24000 + 30000 + 400000, $s->bpjs_employer);
        $this->assertEquals(10000000 + $o->amount + 454000, $s->taxable);
        $this->assertEquals(400000, $s->loan_deduction);
        $this->assertEquals($s->gross - $s->deductions, $s->net);
        PayrollService::post($run);
        PayrollService::pay($run->refresh(), $this->cash()->id, '2026-05-31');
        $this->assertEquals(0, $this->saldo('hutang_gaji'));
        $this->assertEquals(600000, $this->saldo('piutang_karyawan'));
        $this->assertEquals(400000, $loan->refresh()->paid);
        $this->assertBooksOk();
    }

    public function test_thr_sebanding_masa_kerja_dan_pajak_desember(): void
    {
        $lama = $this->employee();
        $baru = $this->employee(['name' => 'Sari', 'joined_at' => '2026-01-01', 'ptkp' => 'TK/0', 'base_salary' => 6000000]);
        $thr = PayrollService::calculate(PayrollRun::create(['name' => 'THR', 'kind' => 'thr', 'period' => '2026-03', 'date' => '2026-03-10']));
        $this->assertEquals(10000000, $thr->payslips->firstWhere('employee_id', $lama->id)->gross);
        $this->assertEquals(1000000, $thr->payslips->firstWhere('employee_id', $baru->id)->gross);

        $total = 0;
        for ($m = 1; $m <= 12; $m++) {
            $run = PayrollService::calculate(PayrollRun::create(['name' => "Gaji $m", 'period' => sprintf('2026-%02d', $m), 'date' => Carbon::create(2026, $m)->endOfMonth()]));
            PayrollService::post($run);
            $total += $run->payslips()->where('employee_id', $lama->id)->value('pph21');
        }
        $gross = 12 * 10454000;
        $this->assertEquals(Pph21::annual('K/0', $gross, 12 * 300000), $total);
        $this->assertBooksOk();
    }

    public function test_absen_telat_lokasi_dan_cuti(): void
    {
        $e = $this->employee();
        $this->company->saveSettings(['hr' => ['office' => ['lat' => -7.2575, 'lng' => 112.7521, 'radius' => 100]]]);
        $in = HrService::clock($e, -7.2575, 112.7521, 'web', Carbon::parse('2026-05-04 08:30'));
        $this->assertSame(['terlambat', 30], [$in->status, (int) $in->late_minutes]);
        $out = HrService::clock($e, -7.2575, 112.7521, 'web', Carbon::parse('2026-05-04 17:00'));
        $this->assertEquals(450, $out->worked_minutes);
        try {
            HrService::clock($e, -7.30, 112.75, 'web', Carbon::parse('2026-05-05 08:00'));
            $this->fail('Di luar radius');
        } catch (BizException) {
        }
        $type = LeaveType::where('name', 'Cuti tahunan')->first();
        $leave = HrService::requestLeave(['employee_id' => $e->id, 'leave_type_id' => $type->id, 'starts_at' => '2026-05-08', 'ends_at' => '2026-05-11']);
        $this->assertSame(2, (int) $leave->days);
        HrService::approveLeave($leave);
        $this->assertSame(10, HrService::leaveBalance($e, 2026));
        $this->expectException(BizException::class);
        HrService::requestLeave(['employee_id' => $e->id, 'leave_type_id' => $type->id, 'starts_at' => '2026-05-11', 'ends_at' => '2026-05-12']);
    }

    public function test_proyek_termin_retensi_timesheet_dan_laba(): void
    {
        $e = $this->employee();
        $p = Project::create(['name' => 'Ruko', 'partner_id' => $this->customer()->id, 'contract_value' => 100000000, 'retention_pct' => 5, 'budget' => 70000000]);
        Task::create(['project_id' => $p->id, 'title' => 'Pondasi', 'progress' => 100, 'weight' => 3]);
        Task::create(['project_id' => $p->id, 'title' => 'Atap', 'progress' => 0, 'weight' => 1]);
        ProjectService::refreshProgress($p);
        $this->assertEquals(75, $p->refresh()->progress);
        $m = $p->milestones()->create(['name' => 'Termin 1', 'percent' => 50, 'progress_required' => 70]);
        $doc = ProjectService::billMilestone($m);
        $this->assertEquals(47500000, $doc->total);
        $this->assertEquals(2500000, $p->milestones()->where('name', 'Retensi')->value('amount'));
        DocumentService::submit($doc);
        Timesheet::create(['employee_id' => $e->id, 'project_id' => $p->id, 'date' => now(), 'hours' => 8, 'rate' => 100000, 'cost' => 400000, 'status' => 'disetujui']);
        $this->assertEquals(800000, ProjectService::billTimesheets($p)->total);
        $profit = ProjectService::profit($p);
        $this->assertEquals([47500000, 400000, 47100000], [$profit['pendapatan'], $profit['tenaga'], $profit['laba']]);
    }

    public function test_servis_sewa_dan_sla(): void
    {
        $part = $this->product(['sale_price' => 50000]);
        $this->stock($part, 5, 20000);
        $c = $this->customer();
        $s = ServiceOrder::create(['title' => 'Servis AC', 'partner_id' => $c->id, 'fee' => 150000]);
        $s->parts()->create(['product_id' => $part->id, 'qty' => 2, 'price' => 50000]);
        $doc = ProjectService::finishService($s);
        $this->assertEquals(250000, $doc->total);
        $this->assertEquals(3, $part->refresh()->qty_on_hand);

        $r = Rental::create(['partner_id' => $c->id, 'starts_at' => '2026-05-01', 'ends_at' => '2026-05-03', 'deposit' => 100000, 'penalty_per_day' => 60000]);
        $r->lines()->create(['description' => 'Genset', 'qty' => 1, 'rate' => 200000]);
        $this->assertEquals(600000, ProjectService::startRental($r)->total);
        ProjectService::returnRental($r->refresh(), '2026-05-05');
        $this->assertEquals(120000, $r->refresh()->penalty);
        $this->assertEquals(0, $this->saldo('titipan_deposit'));
        $this->assertBooksOk();

        $this->company->saveSettings(['sla' => ['work_hours_only' => true]]);
        $this->assertSame('2026-05-11 09:00', ProjectService::slaDue('mendesak', Carbon::parse('2026-05-08 16:00'))->format('Y-m-d H:i'));
    }

    public function test_otomasi_dan_webhook(): void
    {
        Http::fake(['*' => Http::response('ok')]);
        Webhook::create(['name' => 'Toko', 'url' => 'https://contoh.test/hook', 'secret' => 'rahasia', 'events' => ['documents.diposting']]);
        Automation::create(['name' => 'Faktur besar', 'event' => 'documents.diposting', 'field' => 'total', 'operator' => '>', 'value' => '50000', 'action' => 'aktivitas', 'params' => ['pesan' => 'Cek {number} milik {partner.name} {token}']]);
        $p = $this->product(['type' => 'jasa']);
        $c = $this->customer();
        $inv = $this->doc('faktur_jual', $c, [['product_id' => $p->id, 'qty' => 1]]);
        $this->doc('faktur_jual', $c, [['product_id' => $p->id, 'qty' => 1, 'price' => 100]]);
        $this->assertSame(1, $inv->activities()->count());
        $this->assertSame("Cek {$inv->number} milik Toko Maju", trim($inv->activities()->first()->title));
        $delivery = WebhookDelivery::first();
        (new SendWebhook($delivery->id))->handle();
        $this->assertSame(200, (int) $delivery->refresh()->status_code);
        Http::assertSent(fn ($r) => $r->hasHeader('X-ERP-Signature', hash_hmac('sha256', $r->body(), 'rahasia')) && ! str_contains($r->body(), '"token"'));
    }

    public function test_ramalan_mengikuti_tren(): void
    {
        $this->assertEquals([50.0, 60.0], ForecastService::series([10, 20, 30, 40], 2));
        $this->assertEquals([0.0], ForecastService::series([], 1));
    }
}
