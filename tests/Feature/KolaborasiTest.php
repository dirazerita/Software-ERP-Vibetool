<?php

namespace Tests\Feature;

use App\Exceptions\BizException;
use App\Filament\Pages\Obrolan;
use App\Filament\Pages\Sdm\Belajar;
use App\Filament\Pages\Sdm\RuangSaya;
use App\Models\Attendance;
use App\Models\AttendanceDevice;
use App\Models\AttendanceLog;
use App\Models\ChatMessage;
use App\Models\ChatRoom;
use App\Models\Company;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Document;
use App\Models\Employee;
use App\Models\Partner;
use App\Models\User;
use App\Models\VendorInvoice;
use App\Services\ChatService;
use App\Services\CourseService;
use App\Services\DeviceService;
use App\Services\HrService;
use App\Services\VendorPortalService;
use App\Support\Perm;
use App\Support\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\DemoTestCase;

/** Obrolan, kursus, mesin absensi, dan portal pemasok. */
class KolaborasiTest extends DemoTestCase
{
    protected Company $c;

    protected function setUp(): void
    {
        parent::setUp();
        $this->c = Company::where('slug', 'kopi-nusantara-jaya')->firstOrFail();
        $this->masuk('pemilik');
    }

    protected function masuk(string $who): User
    {
        $this->flushSession();
        $u = User::where('email', $who.'@demo.test')->first();
        $this->actingAs($u);
        Perm::flush();
        filament()->setCurrentPanel(filament()->getPanel('app'));
        filament()->setTenant($this->c, true);
        Tenant::set($this->c);

        return $u;
    }

    public function test_obrolan_berdua_dan_grup(): void
    {
        Storage::fake('local');
        $sales = User::where('email', 'sales@demo.test')->first();
        $room = ChatService::direct($sales->id);
        $this->assertSame($room->id, ChatService::direct($sales->id)->id, 'Pasangan yang sama memakai ruang yang sama');
        Livewire::test(Obrolan::class)->call('buka', $room->id)->set('pesan', 'Halo dari pemilik')->set('berkas', UploadedFile::fake()->image('stok.png'))->call('kirim')->assertHasNoErrors()->assertSee('Halo dari pemilik');
        $m = ChatMessage::where('chat_room_id', $room->id)->latest('id')->first();
        $this->assertSame('stok.png', $m->file_name);

        $this->masuk('sales');
        $this->assertSame(1, (int) ChatService::rooms()->firstWhere('id', $room->id)->baru);
        $this->get(route('berkas.obrolan', $m->id))->assertOk();
        Livewire::test(Obrolan::class)->call('buka', $room->id)->assertSee('Halo dari pemilik');
        $this->assertSame(0, (int) ChatService::rooms()->firstWhere('id', $room->id)->baru);
        $this->assertThrows(fn () => ChatService::remove($m->id));

        // Orang di luar ruang tidak bisa membaca, mengirim, atau membuka berkasnya.
        $this->masuk('gudang');
        Livewire::test(Obrolan::class)->call('buka', $room->id)->assertNotFound();
        Livewire::test(Obrolan::class)->set('ruang', $room->id)->assertNotFound();
        $this->get(route('berkas.obrolan', $m->id))->assertNotFound();
        $this->assertThrows(fn () => ChatService::send($room->id, 'nyelonong'));

        $this->masuk('pemilik');
        $group = ChatService::group('Rapat', [$sales->id]);
        $this->assertCount(2, $group->members);
        ChatService::setMembers($group, []);
        $this->assertCount(1, $group->members()->get());
        ChatService::remove($m->id);
        $this->assertNull($m->refresh()->body);
        $this->get(route('berkas.obrolan', $m->id))->assertNotFound();
        $this->assertGreaterThan(0, ChatRoom::count());
    }

    public function test_kursus_sampai_sertifikat(): void
    {
        $u = $this->masuk('produksi');
        $me = Employee::where('user_id', $u->id)->firstOrFail();
        $course = Course::firstOrFail();
        $e = CourseEnrollment::firstOrCreate(['course_id' => $course->id, 'employee_id' => $me->id]);
        $lw = Livewire::test(Belajar::class)->call('buka', $e->id)->assertSee('Sebelum mesin dinyalakan');
        $this->assertThrows(fn () => CourseService::submitQuiz($e->refresh(), []), BizException::class);
        foreach ($course->lessons as $l) {
            $lw->call('selesai', $l->id);
        }
        $lw->assertSet('kuis', true);
        $right = $course->questions->pluck('answer', 'id')->all();
        $wrong = array_map(fn ($a) => $a === 'a' ? 'b' : 'a', $right);
        $lw->set('jawaban', $wrong)->call('kirimKuis');
        $this->assertSame('berjalan', $e->refresh()->status);
        $lw->set('jawaban', $right)->call('kirimKuis');
        $this->assertSame('lulus', $e->refresh()->status);
        $this->assertSame(2, (int) $e->attempts);
        $this->assertStringStartsWith('%PDF', $this->get(route('sertifikat', $e->token))->assertOk()->getContent());
        $other = CourseEnrollment::where('status', '!=', 'lulus')->firstOrFail();
        $this->get(route('sertifikat', $other->token))->assertNotFound();
        // Peserta lain tidak bisa dibuka lewat nomor pesertanya.
        Livewire::test(Belajar::class)->call('buka', $other->id)->assertSee('Kursus saya');
        $this->assertSame('https://www.youtube-nocookie.com/embed/abcdefghijk', CourseService::embed('https://youtu.be/abcdefghijk'));
        $this->assertNull(CourseService::embed('https://contoh.test/"onload=x'));
    }

    public function test_absen_wajib_foto(): void
    {
        Storage::fake('local');
        $this->c->saveSettings(['hr.selfie' => true]);
        $u = $this->masuk('gudang');
        Tenant::set($this->c->refresh());
        $e = Employee::where('user_id', $u->id)->firstOrFail();
        Attendance::where('employee_id', $e->id)->where('date', now()->format('Y-m-d'))->delete();
        Livewire::test(RuangSaya::class)->call('absen', -7.25, 112.75, 12.0, null);
        $this->assertFalse(Attendance::where('employee_id', $e->id)->where('date', now()->format('Y-m-d'))->exists());
        Livewire::test(RuangSaya::class)->call('absen', -7.25, 112.75, 12.0, 'data:image/jpeg;base64,'.base64_encode('bukan gambar'));
        $this->assertFalse(Attendance::where('employee_id', $e->id)->where('date', now()->format('Y-m-d'))->exists());
        $img = imagecreatetruecolor(60, 60);
        ob_start();
        imagejpeg($img);
        $photo = 'data:image/jpeg;base64,'.base64_encode(ob_get_clean());
        Livewire::test(RuangSaya::class)->call('absen', -7.25, 112.75, 12.0, $photo);
        $a = Attendance::where('employee_id', $e->id)->where('date', now()->format('Y-m-d'))->firstOrFail();
        $this->get(route('berkas.absen', [$a->id, 'masuk']))->assertOk();
        $this->masuk('sales');
        $this->get(route('berkas.absen', [$a->id, 'masuk']))->assertForbidden();
        $this->assertThrows(fn () => HrService::clock($e, 1, 1, 'android', null, 'x', 5, true), BizException::class);
    }

    public function test_mesin_sidik_jari(): void
    {
        $e = Employee::whereNotNull('shift_id')->whereHas('shift', fn ($q) => $q->where('is_night', false))->firstOrFail();
        $e->update(['device_pin' => '77']);
        $day = now()->subDays(40)->format('Y-m-d');
        Attendance::where('employee_id', $e->id)->where('date', $day)->delete();
        $this->get('/iclock/cdata?SN=ASING&options=all')->assertForbidden();
        $hello = $this->get('/iclock/cdata?SN=DEMO0001&options=all&pushver=2.4.0')->assertOk()->getContent();
        $this->assertStringStartsWith('GET OPTION FROM: DEMO0001', $hello);
        // Urutannya acak dan sebagian dikirim dua kali, seperti mesin yang baru tersambung lagi.
        $body = "77\t$day 17:05:00\t1\t1\t\t0\t0\r\n77\t$day 07:55:12\t0\t1\t\t0\t0\r\n999\t$day 08:00:00\t0\t1\r\nrusak\r\n";
        $post = fn () => $this->call('POST', '/iclock/cdata?SN=DEMO0001&table=ATTLOG&Stamp=9999', [], [], [], ['CONTENT_TYPE' => 'text/plain'], $body)->assertOk()->getContent();
        $this->assertSame('OK: 3', $post());
        $this->assertSame('OK: 3', $post());
        Tenant::set($this->c);
        $a = Attendance::where('employee_id', $e->id)->where('date', $day)->firstOrFail();
        $this->assertSame('07:55', $a->check_in->format('H:i'));
        $this->assertSame('17:05', $a->check_out->format('H:i'));
        $this->assertSame(3, AttendanceLog::count());
        $this->assertSame('asing', AttendanceLog::where('pin', '999')->value('status'));
        $this->assertNotNull(AttendanceDevice::where('serial', 'DEMO0001')->value('last_seen_at'));
        $this->assertSame('OK', $this->get('/iclock/getrequest?SN=DEMO0001')->getContent());

        // Nomor yang baru dikenal belakangan tetap masuk absensi, juga berkas USB.
        $f = Employee::whereKeyNot($e->id)->whereNotNull('shift_id')->firstOrFail();
        Attendance::where('employee_id', $f->id)->where('date', $day)->delete();
        $f->update(['device_pin' => '999']);
        $this->assertSame(1, DeviceService::retry());
        $r = DeviceService::store("  999\t$day 16:30:00\t1\t1\t1\t0\r\n", null, true);
        $this->assertSame(['dibaca' => 1, 'baru' => 1, 'asing' => 0], $r);
        $this->assertSame('16:30', Attendance::where('employee_id', $f->id)->where('date', $day)->first()->check_out->format('H:i'));
    }

    public function test_portal_pemasok(): void
    {
        Storage::fake('local');
        $po = Document::where('type', 'pesanan_beli')->where('status', 'terbuka')->whereHas('lines', fn ($q) => $q->whereColumn('qty_done', '>', 'qty_billed'))->first()
            ?? Document::where('type', 'pesanan_beli')->where('status', 'terbuka')->firstOrFail();
        $v = $po->partner;
        $other = Document::where('type', 'pesanan_beli')->where('partner_id', '!=', $v->id)->whereIn('status', ['terbuka', 'selesai'])->first();
        $slug = $this->c->slug;
        auth()->logout();
        $this->flushSession();
        $this->get("/pemasok/$slug")->assertOk()->assertSee('Kirim kode masuk');
        $this->get("/pemasok/$slug/pesanan/{$po->id}")->assertRedirect("/pemasok/$slug");
        $this->post("/pemasok/$slug/kode", ['email' => 'tidak@ada.test'])->assertSessionHas('ok');
        $this->assertCount(0, app('mailer')->getSymfonyTransport()->messages());
        $this->post("/pemasok/$slug/kode", ['email' => strtoupper($v->email)])->assertSessionHas('ok');
        $sent = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(1, $sent);
        preg_match('/: (\d{6})/', $sent[0]->getOriginalMessage()->getTextBody(), $m);
        $this->post("/pemasok/$slug/masuk", ['email' => $v->email, 'kode' => $m[1] === '111111' ? '222222' : '111111'])->assertSessionHas('galat');
        $this->post("/pemasok/$slug/masuk", ['email' => $v->email, 'kode' => $m[1]])->assertRedirect("/pemasok/$slug");
        $this->get("/pemasok/$slug")->assertOk()->assertSee($po->number);
        $this->get("/pemasok/$slug/pesanan/{$po->id}")->assertOk();
        $this->get("/pemasok/$slug/pesanan/{$po->id}/pdf")->assertOk();
        $other && $this->get("/pemasok/$slug/pesanan/{$other->id}")->assertNotFound();
        $this->post("/pemasok/$slug/pesanan/{$po->id}/konfirmasi", ['janji' => now()->addDays(3)->format('Y-m-d')])->assertSessionHas('ok');
        $this->assertSame(now()->addDays(3)->format('Y-m-d'), $po->refresh()->meta['pemasok']['janji']);
        $kirim = fn () => $this->post("/pemasok/$slug/pesanan/{$po->id}/faktur", ['number' => 'INV-V-1', 'date' => now()->format('Y-m-d'), 'amount' => 5000, 'berkas' => UploadedFile::fake()->create('faktur.pdf', 20, 'application/pdf')]);
        $kirim()->assertSessionHas('ok');
        $kirim()->assertSessionHas('galat');

        $this->masuk('pemilik');
        $inv = VendorInvoice::firstOrFail();
        if ($po->lines()->whereColumn('qty_done', '>', 'qty_billed')->exists()) {
            $bill = VendorPortalService::accept($inv);
            $this->assertSame('draft', $bill->status);
            $this->assertSame('INV-V-1', $bill->reference);
            $this->assertThrows(fn () => VendorPortalService::accept($inv->refresh()), BizException::class);
        } else {
            VendorPortalService::reject($inv, 'Barang belum datang');
            $this->assertSame('ditolak', $inv->refresh()->status);
        }

        // Pendaftaran hanya bila dibuka, dan baru bisa masuk setelah disetujui.
        $this->get("/pemasok/$slug/daftar")->assertNotFound();
        $this->c->saveSettings(['purchase.vendor_signup' => true]);
        $data = ['name' => 'CV Baru', 'contact_person' => 'Ina', 'email' => 'ina@baru.test', 'phone' => '0812', 'address' => 'Jl. A', 'vendor_profile' => 'Kemasan'];
        $this->post("/pemasok/$slug/daftar", $data)->assertSessionHas('ok');
        $p = Partner::where('email', 'ina@baru.test')->firstOrFail();
        $n = count(app('mailer')->getSymfonyTransport()->messages());
        VendorPortalService::sendCode('ina@baru.test');
        $this->assertCount($n, app('mailer')->getSymfonyTransport()->messages());
        VendorPortalService::decide($p, true);
        VendorPortalService::sendCode('ina@baru.test');
        $this->assertGreaterThan($n, count(app('mailer')->getSymfonyTransport()->messages()));
    }
}
