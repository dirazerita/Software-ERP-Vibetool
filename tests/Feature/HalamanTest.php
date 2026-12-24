<?php

namespace Tests\Feature;

use App\Erp\DocumentResource;
use App\Models\Company;
use App\Models\User;
use App\Support\Kamus;
use App\Support\Perm;
use App\Support\Tenant;
use Filament\Resources\Resource;
use Tests\DemoTestCase;

/** Membuka setiap layar dengan data contoh. Satu halaman galat berarti tes ini gagal. */
class HalamanTest extends DemoTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Tenant::set($this->company());
    }

    protected function company(): Company
    {
        return Company::where('slug', 'kopi-nusantara-jaya')->firstOrFail();
    }

    /** @return array<string, string> url => nama */
    protected function urls(): array
    {
        $panel = filament()->getPanel('app');
        filament()->setCurrentPanel($panel);
        filament()->setTenant($this->company(), true);
        $out = [];
        foreach ($panel->getPages() as $page) {
            $out[$page::getUrl()] = class_basename($page);
        }
        foreach ($panel->getResources() as $r) {
            /** @var class-string<resource> $r */
            $pages = $r::getPages();
            $out[$r::getUrl('index')] = class_basename($r).' index';
            isset($pages['create']) && $r::canCreate() && $out[$r::getUrl('create')] = class_basename($r).' create';
            foreach ($r::getEloquentQuery()->latest('id')->limit(is_subclass_of($r, DocumentResource::class) ? 3 : 1)->get() as $record) {
                foreach (['view', 'edit'] as $p) {
                    if (isset($pages[$p]) && ($p === 'view' || $r::canEdit($record))) {
                        $out[$r::getUrl($p, ['record' => $record])] = class_basename($r).' '.$p;
                    }
                }
            }
        }

        return $out;
    }

    /** Tiap peran: layar yang boleh harus terbuka, yang tidak boleh harus ditolak, dan tidak ada yang galat. */
    public function test_hak_akses_tiap_peran(): void
    {
        $panel = filament()->getPanel('app');
        $bad = [];
        $deny = ['kasir' => ['BukuBesar', 'JournalResource', 'SalaryResource', 'PayrollRunResource', 'PengaturanPerusahaan', 'RoleResource'], 'sales' => ['SalaryResource', 'PayrollRunResource', 'JournalResource', 'Pengguna'], 'gudang' => ['SalaryResource', 'LabaRugi', 'PaymentResource'], 'keuangan' => ['RoleResource'], 'produksi' => ['PayrollRunResource', 'JournalResource'], 'hrd' => ['JournalResource', 'InvoiceResource']];
        foreach ($deny as $who => $closed) {
            $this->flushSession();
            $this->actingAs(User::where('email', $who.'@demo.test')->first());
            Perm::flush();
            filament()->setCurrentPanel($panel);
            filament()->setTenant($this->company(), true);
            Tenant::set($this->company());
            $open = 0;
            $list = [];
            foreach ([...$panel->getPages(), ...$panel->getResources()] as $class) {
                $list[] = [$class, $class::canAccess(), is_subclass_of($class, Resource::class) ? $class::getUrl('index') : $class::getUrl()];
            }
            foreach ($list as [$class, $ok, $url]) {
                in_array(class_basename($class), $closed, true) && $ok && $bad[] = "$who boleh membuka ".class_basename($class);
                $status = $this->get($url)->status();
                $open += $ok ? 1 : 0;
                $status === ($ok ? 200 : 403) || $bad[] = "$who $class $status, seharusnya ".($ok ? 200 : 403);
            }
            $this->assertGreaterThan(5, $open, $who);
        }
        // Perusahaan lain tidak terlihat sama sekali.
        $this->get('/app/kopi-nusantara-retail')->assertNotFound();
        $this->assertSame([], $bad, implode("\n", $bad));
    }

    public function test_semua_layar_terbuka_untuk_pemilik(): void
    {
        $this->actingAs(User::where('email', 'pemilik@demo.test')->first());
        $bad = [];
        $urls = $this->urls();
        foreach ($urls as $url => $name) {
            $res = $this->get($url);
            if ($res->status() !== 200) {
                $e = $res->exception;
                $bad[] = $name.' '.$res->status().' '.($e ? mb_substr($e->getMessage(), 0, 230).' @'.basename($e->getFile()).':'.$e->getLine() : '');
            }
        }
        $this->assertGreaterThan(150, count($urls));
        $this->assertSame([], $bad, implode("\n", $bad));
    }

    /** Semua layar dalam bahasa Inggris: terbuka, dan tidak ada teks layar yang masih berbahasa Indonesia. */
    public function test_semua_layar_berbahasa_inggris(): void
    {
        $u = User::where('email', 'pemilik@demo.test')->first();
        $u->update(['locale' => 'en']);
        $this->actingAs($u);
        $code = '';
        foreach (['app', 'config', 'resources/views'] as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($dir), \FilesystemIterator::SKIP_DOTS)) as $f) {
                $code .= file_get_contents($f->getPathname());
            }
        }
        $seen = [];
        $page = '';
        Kamus::$missing = function (string $t) use (&$seen, &$page) {
            $seen[$t] ??= $page;
        };
        foreach ($this->urls() as $url => $page) {
            $this->get($url)->assertOk();
        }
        Kamus::$missing = null;
        // Isi data contoh memang berbahasa Indonesia; yang diperiksa hanya teks yang berasal dari kode.
        $bad = array_filter($seen, fn ($p, $t) => ! in_array($t, ['HARI', 'JAM'], true) && ! str_starts_with($t, 'Dibuat Oleh :') && preg_match(BahasaTest::CIRI, $t) && str_contains($code, $t), ARRAY_FILTER_USE_BOTH);
        $this->assertSame([], $bad);
    }
}
