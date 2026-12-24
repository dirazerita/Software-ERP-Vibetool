<?php

namespace Tests\Feature;

use App\Exceptions\BizException;
use App\Models\Attendance;
use App\Models\Bom;
use App\Models\EmissionEntry;
use App\Models\EmissionFactor;
use App\Models\EmissionOffset;
use App\Models\Employee;
use App\Models\Incident;
use App\Models\Vehicle;
use App\Models\VehicleLog;
use App\Models\WasteRecord;
use App\Models\WorkCenter;
use App\Models\WorkPermit;
use App\Services\CarbonService;
use App\Services\SafetyService;
use Tests\ErpTestCase;

/** Emisi karbon dan keselamatan kerja. */
class LingkunganTest extends ErpTestCase
{
    public function test_emisi_dari_bbm_dan_faktor_yang_berubah(): void
    {
        $this->assertSame(13, CarbonService::seed('batam'));
        $this->assertSame(0, CarbonService::seed('batam'));
        $solar = EmissionFactor::where('code', 'SOLAR48')->sole();
        $v = Vehicle::create(['plate' => 'D 1 X', 'name' => 'Truk', 'emission_factor_id' => $solar->id]);
        VehicleLog::create(['vehicle_id' => $v->id, 'kind' => 'bbm', 'date' => now(), 'liters' => 100]);
        VehicleLog::create(['vehicle_id' => $v->id, 'kind' => 'tol', 'date' => now(), 'cost' => 5000]);
        $this->assertSame(1, CarbonService::collect());
        $this->assertSame(0, CarbonService::collect());
        $listrik = EmissionFactor::where('category', 'listrik')->sole();
        EmissionEntry::create(CarbonService::fill(['date' => now()->format('Y-m-d'), 'emission_factor_id' => $listrik->id, 'qty' => 1000]));
        $listrik->update(['factor' => 0.5]);
        EmissionOffset::create(['date' => now(), 'name' => 'Hutan', 'tons' => 0.5, 'retired_at' => now()]);
        EmissionOffset::create(['date' => now(), 'name' => 'Belum dipakai', 'tons' => 9]);
        $s = CarbonService::summary(now()->startOfMonth()->format('Y-m-d'), now()->format('Y-m-d'));
        $this->assertEqualsWithDelta(0.2673, $s['cakupan'][1], 0.0001);
        $this->assertEqualsWithDelta(0.76, $s['cakupan'][2], 0.0001, 'Catatan lama tetap memakai faktor saat dicatat.');
        $this->assertEqualsWithDelta(0.5273, $s['bersih'], 0.0001);
    }

    public function test_jejak_karbon_produk_bertingkat(): void
    {
        CarbonService::seed('nasional');
        $wc = WorkCenter::create(['code' => 'A', 'name' => 'A', 'kwh_per_hour' => 10]);
        $baja = $this->product(['co2e' => 2]);
        $rangka = $this->product(['is_manufactured' => true]);
        $meja = $this->product(['is_manufactured' => true]);
        $cat = $this->product(['name' => 'Cat']);
        $b1 = Bom::create(['product_id' => $rangka->id, 'qty' => 1]);
        $b1->lines()->create(['product_id' => $baja->id, 'qty' => 5]);
        $b2 = Bom::create(['product_id' => $meja->id, 'qty' => 2]);
        $b2->lines()->create(['product_id' => $rangka->id, 'qty' => 2]);
        $b2->lines()->create(['product_id' => $cat->id, 'qty' => 1]);
        $b2->operations()->create(['work_center_id' => $wc->id, 'name' => 'Las', 'sequence' => 1, 'minutes' => 60]);
        $x = CarbonService::product($meja);
        $this->assertEqualsWithDelta(10 + 10 * 0.79 / 2, $x['total'], 0.0001);
        $this->assertSame(['Cat'], $x['kurang']);
    }

    public function test_angka_kecelakaan_dan_penutupan_insiden(): void
    {
        $e = Employee::create(['code' => 'K1', 'name' => 'Asep', 'joined_at' => '2025-01-01']);
        Attendance::create(['employee_id' => $e->id, 'date' => now(), 'worked_minutes' => 60 * 50000]);
        $i = Incident::create(['occurred_at' => now()->subDays(3), 'place' => 'Gudang', 'kind' => 'lti', 'description' => 'Terpeleset', 'lost_days' => 5, 'employee_id' => $e->id]);
        Incident::create(['occurred_at' => now(), 'place' => 'Gudang', 'kind' => 'near_miss', 'description' => 'Palet jatuh']);
        $from = now()->subDays(20)->format('Y-m-d');
        $r = SafetyService::rates($from, now()->format('Y-m-d'));
        $this->assertEquals([50000, 20, 100, 20, 3], [$r['jam'], $r['kekerapan'], $r['keparahan'], $r['trir'], $r['aman_sejak']]);
        $this->assertCount(1, SafetyService::unreported());
        $this->assertSame(1, SafetyService::remind());
        $this->assertThrows(fn () => SafetyService::close($i), BizException::class);
        $i->update(['root_cause' => 'Lantai basah']);
        $a = $i->actions()->create(['action' => 'Pasang karpet']);
        $this->assertThrows(fn () => SafetyService::close($i), BizException::class);
        $a->update(['done_at' => now()]);
        SafetyService::close($i);
        $this->assertSame('selesai', $i->refresh()->status);
    }

    public function test_izin_kerja_menunggu_pengaman_siap(): void
    {
        $e = Employee::create(['code' => 'K1', 'name' => 'Asep', 'joined_at' => '2025-01-01']);
        $data = ['kind' => 'panas', 'work' => 'Las pipa', 'place' => 'Atap', 'starts_at' => now(), 'ends_at' => now()->addHours(4), 'employee_id' => $e->id, 'hazards' => 'Api'];
        $this->assertThrows(fn () => SafetyService::permit(['ends_at' => now()->subHour()] + $data), BizException::class);
        $p = WorkPermit::create(SafetyService::permit($data));
        $this->assertCount(4, $p->controls);
        $this->assertThrows(fn () => SafetyService::approve($p), BizException::class);
        $p->update(['controls' => array_map(fn ($c) => ['siap' => true] + $c, $p->controls)]);
        SafetyService::approve($p);
        $this->assertSame([$this->owner->id, 'disetujui'], [$p->refresh()->approved_by, $p->status]);
    }

    public function test_risiko_inspeksi_dan_limbah(): void
    {
        $this->assertSame([20, 6], array_values(array_intersect_key(SafetyService::score(['likelihood' => 4, 'severity' => 5, 'likelihood_after' => 2, 'severity_after' => 3]), ['score' => 1, 'score_after' => 1])));
        $this->assertEquals(50, SafetyService::inspect(['items' => [['nama' => 'a', 'hasil' => 'sesuai'], ['nama' => 'b', 'hasil' => 'tidak'], ['nama' => 'c', 'hasil' => 'na']]])['score']);
        WasteRecord::create(['direction' => 'masuk', 'date' => now()->subDays(85), 'name' => 'Oli bekas', 'code' => 'B105d', 'qty' => 100]);
        WasteRecord::create(['direction' => 'masuk', 'date' => now()->subDays(10), 'name' => 'Oli bekas', 'code' => 'B105d', 'qty' => 50]);
        $this->assertSame([150.0, 5], [SafetyService::waste()[0]['sisa'], SafetyService::waste()[0]['batas']]);
        WasteRecord::create(['direction' => 'keluar', 'date' => now(), 'name' => 'Oli bekas', 'code' => 'B105d', 'qty' => 100, 'manifest' => 'M1']);
        $this->assertSame([50.0, 80], [SafetyService::waste()[0]['sisa'], SafetyService::waste()[0]['batas']]);
    }
}
