<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\Asset;
use App\Models\Document;
use App\Models\Employee;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Project;
use App\Models\StudioModule;
use App\Models\StudioRecord;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Warehouse;
use App\Support\Perm;
use App\Support\Rp;
use App\Support\Rumus;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Studio: membuat aplikasi baru tanpa kode. Susunan kolom disimpan di StudioModule, isinya di StudioRecord.data.
 * Semua isian diperiksa dan rumusnya dihitung ulang di sini, dari layar, formulir umum, maupun API.
 */
class StudioService
{
    public const TYPES = [
        'teks' => 'Teks pendek', 'paragraf' => 'Teks panjang', 'angka' => 'Angka', 'uang' => 'Uang', 'persen' => 'Persen', 'tanggal' => 'Tanggal', 'waktu' => 'Tanggal dan jam', 'jam' => 'Jam',
        'ya_tidak' => 'Ya atau tidak', 'pilihan' => 'Satu pilihan', 'banyak' => 'Beberapa pilihan', 'data' => 'Ambil dari data lain', 'rumus' => 'Hitungan otomatis', 'foto' => 'Foto', 'berkas' => 'Berkas', 'tabel' => 'Tabel rincian',
    ];

    /** Jenis yang boleh dipakai di dalam tabel rincian. */
    public const LINE_TYPES = ['teks', 'angka', 'uang', 'persen', 'tanggal', 'ya_tidak', 'pilihan', 'data', 'rumus'];

    public const NUMERIC = ['angka', 'uang', 'persen', 'rumus'];

    public const COLORS = ['gray' => 'Abu-abu', 'info' => 'Biru', 'warning' => 'Kuning', 'success' => 'Hijau', 'danger' => 'Merah'];

    /** Data ERP yang bisa dihubungkan: kunci => [nama, model, kolom nama] */
    public const LINKS = [
        'mitra' => ['Pelanggan & pemasok', Partner::class, 'name'], 'produk' => ['Produk', Product::class, 'name'], 'karyawan' => ['Karyawan', Employee::class, 'name'], 'proyek' => ['Proyek', Project::class, 'name'],
        'dokumen' => ['Dokumen jual/beli', Document::class, 'number'], 'gudang' => ['Gudang', Warehouse::class, 'name'], 'aset' => ['Aset', Asset::class, 'name'], 'kendaraan' => ['Kendaraan', Vehicle::class, 'name'],
    ];

    // ---- Hak akses ----

    public static function designer(): bool
    {
        return Perm::can('studio', 'ubah');
    }

    /** $what: lihat atau ubah. Peran yang dipilih di aplikasi itu, atau hak umum bila tidak dibatasi. */
    public static function can(StudioModule $m, string $what = 'lihat'): bool
    {
        if (static::designer()) {
            return true;
        }
        $role = Perm::role()?->id;
        $edit = array_map('intval', $m->access['ubah'] ?? []);
        $see = array_map('intval', $m->access['lihat'] ?? []);
        if (! $edit && ! $see) {
            return Perm::can('studio', $what === 'ubah' ? 'buat' : 'lihat');
        }

        return $role && (in_array($role, $edit, true) || ($what === 'lihat' && in_array($role, $see, true)));
    }

    /** @return Collection<int, StudioModule> */
    public static function mine(): Collection
    {
        return Tenant::id() && auth()->check() ? StudioModule::where('is_active', true)->orderBy('position')->orderBy('name')->get()->filter(fn ($m) => static::can($m))->values() : collect();
    }

    protected static function must(StudioModule $m, string $what): void
    {
        static::can($m, $what) || throw new BizException('Peran Anda tidak punya hak untuk ini.');
    }

    // ---- Rancangan ----

    public static function key(string $label): string
    {
        $k = trim(preg_replace('/[^a-z0-9]+/', '_', Str::lower(Str::ascii($label))), '_');

        return mb_substr(preg_match('/^[a-z]/', $k) ? $k : 'k_'.$k, 0, 40);
    }

    /** Memeriksa dan merapikan rancangan sebelum disimpan. */
    public static function design(array $d, ?StudioModule $old = null): array
    {
        $name = trim((string) ($d['name'] ?? ''));
        $name === '' && throw new BizException('Beri nama aplikasinya.');
        $was = collect($old?->fields ?? [])->keyBy('key');
        $filled = $old && $old->records()->exists();
        $fields = [];
        foreach (array_values($d['fields'] ?? []) as $f) {
            $f = static::field($f, array_column($fields, 'key'), array_keys(self::TYPES));
            if ($filled && ($w = $was[$f['key']] ?? null) && $w['jenis'] !== $f['jenis']) {
                throw new BizException('Jenis kolom '.$f['label'].' tidak bisa diganti karena sudah ada isinya. Buat kolom baru saja.');
            }
            if ($f['jenis'] === 'tabel') {
                $cols = [];
                foreach (array_values($f['kolom'] ?? []) as $c) {
                    $cols[] = static::field($c, array_column($cols, 'key'), self::LINE_TYPES);
                }
                $cols || throw new BizException('Tabel '.$f['label'].' belum punya kolom.');
                static::formulas($cols, array_column($cols, 'key'));
                $f['kolom'] = $cols;
            } else {
                unset($f['kolom']);
            }
            $fields[] = $f;
        }
        $fields || throw new BizException('Tambahkan paling sedikit satu kolom.');
        static::formulas($fields, static::names($fields));
        $states = [];
        foreach (array_values($d['statuses'] ?? []) as $s) {
            $n = mb_substr(trim((string) ($s['nama'] ?? '')), 0, 40);
            if ($n === '' || in_array($n, array_column($states, 'nama'), true)) {
                throw new BizException('Nama tahap tidak boleh kosong atau sama.');
            }
            $states[] = ['nama' => $n, 'warna' => isset(self::COLORS[$s['warna'] ?? '']) ? $s['warna'] : 'gray', 'peran' => array_values(array_map('intval', $s['peran'] ?? [])), 'kunci' => (bool) ($s['kunci'] ?? false)];
        }
        if ($filled && $states && ($gone = $old->records()->whereNotNull('status')->whereNotIn('status', array_column($states, 'nama'))->value('status'))) {
            throw new BizException('Tahap '.$gone.' masih dipakai. Pindahkan dulu datanya.');
        }
        $slug = $old?->slug ?? static::slug($name);
        if (($d['public_form'] ?? false) && ! collect($fields)->contains(fn ($f) => $f['publik'])) {
            throw new BizException('Tandai kolom mana yang tampil di formulir umum.');
        }

        return [
            'name' => mb_substr($name, 0, 60), 'slug' => $slug, 'icon' => in_array($d['icon'] ?? '', array_keys(static::icons()), true) ? $d['icon'] : 'heroicon-o-squares-2x2', 'description' => mb_substr((string) ($d['description'] ?? ''), 0, 200) ?: null,
            'prefix' => mb_substr(preg_replace('/[^A-Z0-9]/', '', strtoupper((string) ($d['prefix'] ?? ''))), 0, 8) ?: 'DATA', 'fields' => $fields, 'statuses' => $states,
            'access' => ['lihat' => array_values(array_map('intval', $d['access']['lihat'] ?? [])), 'ubah' => array_values(array_map('intval', $d['access']['ubah'] ?? []))],
            'public_form' => (bool) ($d['public_form'] ?? false), 'public_note' => mb_substr((string) ($d['public_note'] ?? ''), 0, 1000) ?: null, 'is_active' => (bool) ($d['is_active'] ?? true),
        ];
    }

    protected static function slug(string $name): string
    {
        $base = $slug = mb_substr(Str::slug($name) ?: 'aplikasi', 0, 50);
        for ($i = 2; StudioModule::where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }

    protected static function field(array $f, array $taken, array $types): array
    {
        $label = mb_substr(trim((string) ($f['label'] ?? '')), 0, 80);
        $label === '' && throw new BizException('Ada kolom yang belum diberi nama.');
        $key = trim((string) ($f['key'] ?? '')) ?: static::key($label);
        preg_match('/^[a-z][a-z0-9_]{0,40}$/', $key) || throw new BizException('Kode kolom '.$label.' hanya boleh huruf kecil, angka, dan garis bawah.');
        in_array($key, $taken, true) && throw new BizException('Ada dua kolom dengan kode '.$key.'.');
        $type = $f['jenis'] ?? 'teks';
        in_array($type, $types, true) || throw new BizException('Jenis kolom '.$label.' tidak dikenal.');
        $out = ['key' => $key, 'label' => $label, 'jenis' => $type, 'wajib' => (bool) ($f['wajib'] ?? false) && ! in_array($type, ['rumus', 'ya_tidak'], true)];
        if (in_array($type, ['pilihan', 'banyak'], true)) {
            $out['pilihan'] = array_values(array_unique(array_filter(array_map(fn ($x) => mb_substr(trim((string) $x), 0, 80), $f['pilihan'] ?? []), fn ($x) => $x !== '')));
            $out['pilihan'] || throw new BizException('Isi pilihan untuk kolom '.$label.'.');
        }
        if ($type === 'data') {
            $out['tujuan'] = (string) ($f['tujuan'] ?? '');
            isset(static::linkOptions()[$out['tujuan']]) || throw new BizException('Pilih sumber data untuk kolom '.$label.'.');
        }
        if ($type === 'rumus') {
            $out['rumus'] = trim((string) ($f['rumus'] ?? ''));
            $out['rumus'] === '' && throw new BizException('Isi rumus untuk kolom '.$label.'.');
            $out['uang'] = (bool) ($f['uang'] ?? false);
        }

        return $out + ['tabel' => (bool) ($f['tabel'] ?? false), 'saring' => (bool) ($f['saring'] ?? false), 'publik' => (bool) ($f['publik'] ?? false) && ! in_array($type, ['rumus', 'data', 'foto', 'berkas', 'tabel'], true), 'bagian' => mb_substr(trim((string) ($f['bagian'] ?? '')), 0, 60) ?: null,
            'lebar' => (bool) ($f['lebar'] ?? false), 'bantuan' => mb_substr((string) ($f['bantuan'] ?? ''), 0, 200) ?: null, 'bawaan' => mb_substr((string) ($f['bawaan'] ?? ''), 0, 200) ?: null, 'kolom' => $f['kolom'] ?? []];
    }

    /** Nama yang bisa dipakai di rumus, termasuk jumlah tiap kolom angka di tabel rincian. */
    public static function names(array $fields): array
    {
        $out = [];
        foreach ($fields as $f) {
            if ($f['jenis'] === 'tabel') {
                $out[] = $f['key'].'_baris';
                foreach ($f['kolom'] as $c) {
                    in_array($c['jenis'], self::NUMERIC, true) && $out[] = $f['key'].'_'.$c['key'];
                }
            } elseif (! in_array($f['jenis'], ['foto', 'berkas', 'banyak', 'data'], true)) {
                $out[] = $f['key'];
            }
        }

        return $out;
    }

    protected static function formulas(array $fields, array $names): void
    {
        $known = array_diff($names, array_column(array_filter($fields, fn ($f) => $f['jenis'] === 'rumus'), 'key'));
        foreach ($fields as $f) {
            if ($f['jenis'] === 'rumus') {
                try {
                    // Rumus boleh memakai rumus lain yang ada di atasnya.
                    Rumus::periksa($f['rumus'], $known);
                } catch (BizException $e) {
                    throw new BizException('Kolom '.$f['label'].': '.$e->getMessage());
                }
                $known[] = $f['key'];
            }
        }
    }

    public static function linkOptions(): array
    {
        return array_map(fn ($l) => $l[0], self::LINKS) + ['pengguna' => 'Pengguna'] + StudioModule::orderBy('name')->get()->mapWithKeys(fn ($m) => ['studio:'.$m->id => 'Aplikasi '.$m->name])->all();
    }

    public static function icons(): array
    {
        return ['heroicon-o-squares-2x2' => 'Kotak', 'heroicon-o-clipboard-document-check' => 'Daftar periksa', 'heroicon-o-truck' => 'Truk', 'heroicon-o-wrench-screwdriver' => 'Perkakas', 'heroicon-o-key' => 'Kunci', 'heroicon-o-book-open' => 'Buku', 'heroicon-o-calendar-days' => 'Kalender', 'heroicon-o-users' => 'Orang', 'heroicon-o-home-modern' => 'Rumah', 'heroicon-o-heart' => 'Hati', 'heroicon-o-academic-cap' => 'Topi wisuda', 'heroicon-o-megaphone' => 'Pengeras suara', 'heroicon-o-archive-box' => 'Kardus', 'heroicon-o-camera' => 'Kamera', 'heroicon-o-map-pin' => 'Penanda tempat', 'heroicon-o-beaker' => 'Tabung uji'];
    }

    public static function saveModule(array $data, ?StudioModule $m = null): StudioModule
    {
        Perm::authorize('studio', 'ubah');
        $data = static::design($data, $m);
        if ($m) {
            $m->update($data);
            // Rumus dan judul mengikuti rancangan terbaru.
            $m->records()->lazyById(200)->each(fn (StudioRecord $r) => static::refresh($m, $r));

            return $m;
        }

        return StudioModule::create($data + ['position' => (int) StudioModule::max('position') + 1]);
    }

    protected static function refresh(StudioModule $m, StudioRecord $r): void
    {
        $r->setRelation('studioModule', $m);
        $data = static::compute($m->fields, $r->data ?? []);
        $first = $m->statuses[0]['nama'] ?? null;
        StudioRecord::whereKey($r->id)->update(['data' => json_encode($data), 'title' => static::title($m, $data), 'search' => static::words($m, $data, $r->number), 'status' => $m->statuses ? ($r->status ?? $first) : $r->status]);
    }

    public static function export(StudioModule $m): string
    {
        return json_encode(['erp_vibetool_studio' => 1] + $m->only(['name', 'icon', 'description', 'prefix', 'fields', 'public_note']) + ['statuses' => array_map(fn ($s) => ['peran' => []] + $s, $m->statuses ?? [])], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function import(string $json): StudioModule
    {
        $d = json_decode($json, true);
        if (! is_array($d) || empty($d['erp_vibetool_studio'])) {
            throw new BizException('Berkas ini bukan rancangan dari Studio.');
        }
        foreach ($d['fields'] ?? [] as $i => $f) {
            // Hubungan ke aplikasi buatan sendiri tidak ikut pindah karena nomornya berbeda.
            is_array($f) && str_starts_with((string) ($f['tujuan'] ?? ''), 'studio:') && $d['fields'][$i] = ['jenis' => 'teks'] + $f;
        }

        return static::saveModule(['public_form' => false, 'access' => []] + $d);
    }

    /** Rancangan siap pakai. */
    public static function templates(): array
    {
        $f = fn (string $label, string $jenis, array $x = []) => ['label' => $label, 'jenis' => $jenis] + $x + ['tabel' => true];

        return [
            'inspeksi' => ['name' => 'Inspeksi kendaraan', 'icon' => 'heroicon-o-truck', 'prefix' => 'INS', 'description' => 'Pemeriksaan harian sebelum kendaraan jalan', 'statuses' => [['nama' => 'Baru', 'warna' => 'info'], ['nama' => 'Layak jalan', 'warna' => 'success', 'kunci' => true], ['nama' => 'Perlu perbaikan', 'warna' => 'danger']],
                'fields' => [$f('Kendaraan', 'data', ['tujuan' => 'kendaraan', 'wajib' => true]), $f('Tanggal', 'tanggal', ['wajib' => true, 'bawaan' => 'hari ini', 'saring' => true]), $f('Kilometer', 'angka'), $f('Rem', 'pilihan', ['pilihan' => ['Baik', 'Kurang', 'Rusak'], 'wajib' => true]), $f('Ban', 'pilihan', ['pilihan' => ['Baik', 'Kurang', 'Rusak'], 'wajib' => true]), $f('Lampu menyala', 'ya_tidak'), $f('Foto', 'foto', ['tabel' => false]), $f('Catatan', 'paragraf', ['tabel' => false, 'lebar' => true])]],
            'pinjam' => ['name' => 'Peminjaman barang', 'icon' => 'heroicon-o-key', 'prefix' => 'PJM', 'description' => 'Siapa meminjam apa dan kapan kembali', 'statuses' => [['nama' => 'Diajukan', 'warna' => 'info'], ['nama' => 'Dipinjam', 'warna' => 'warning'], ['nama' => 'Kembali', 'warna' => 'success', 'kunci' => true]],
                'fields' => [$f('Peminjam', 'data', ['tujuan' => 'karyawan', 'wajib' => true, 'saring' => true]), $f('Barang', 'teks', ['wajib' => true]), $f('Tanggal pinjam', 'tanggal', ['wajib' => true, 'bawaan' => 'hari ini']), $f('Rencana kembali', 'tanggal', ['wajib' => true]), $f('Keperluan', 'paragraf', ['tabel' => false, 'lebar' => true])]],
            'biaya' => ['name' => 'Permintaan dana', 'icon' => 'heroicon-o-clipboard-document-check', 'prefix' => 'DNA', 'description' => 'Rincian kebutuhan dengan jumlah otomatis', 'statuses' => [['nama' => 'Konsep', 'warna' => 'gray'], ['nama' => 'Diajukan', 'warna' => 'info'], ['nama' => 'Disetujui', 'warna' => 'success', 'kunci' => true], ['nama' => 'Ditolak', 'warna' => 'danger', 'kunci' => true]],
                'fields' => [$f('Keperluan', 'teks', ['wajib' => true]), $f('Dibutuhkan tanggal', 'tanggal', ['wajib' => true]), $f('Rincian', 'tabel', ['tabel' => false, 'kolom' => [['label' => 'Uraian', 'jenis' => 'teks', 'wajib' => true], ['label' => 'Jumlah', 'jenis' => 'angka', 'wajib' => true], ['label' => 'Harga', 'jenis' => 'uang', 'wajib' => true], ['label' => 'Subtotal', 'jenis' => 'rumus', 'rumus' => 'jumlah * harga', 'uang' => true]]]), $f('Total', 'rumus', ['rumus' => 'rincian_subtotal', 'uang' => true])]],
            'keluhan' => ['name' => 'Keluhan pelanggan', 'icon' => 'heroicon-o-megaphone', 'prefix' => 'KLH', 'description' => 'Diisi pelanggan lewat formulir umum', 'public_form' => true, 'public_note' => 'Ceritakan masalahnya. Kami hubungi Anda secepatnya.', 'statuses' => [['nama' => 'Masuk', 'warna' => 'danger'], ['nama' => 'Ditangani', 'warna' => 'warning'], ['nama' => 'Selesai', 'warna' => 'success']],
                'fields' => [$f('Nama', 'teks', ['wajib' => true, 'publik' => true]), $f('Telepon', 'teks', ['wajib' => true, 'publik' => true]), $f('Jenis keluhan', 'pilihan', ['pilihan' => ['Barang rusak', 'Kiriman terlambat', 'Pelayanan', 'Lainnya'], 'wajib' => true, 'publik' => true, 'saring' => true]), $f('Ceritanya', 'paragraf', ['wajib' => true, 'publik' => true, 'lebar' => true, 'tabel' => false])]],
        ];
    }

    // ---- Isi ----

    /** Menyimpan satu data. $public membatasi ke kolom formulir umum. */
    public static function save(StudioModule $m, array $in, ?StudioRecord $r = null, string $source = 'pengguna'): StudioRecord
    {
        $public = $source === 'formulir';
        $public || static::must($m, 'ubah');
        if ($r && static::locked($m, $r) && ! static::designer()) {
            throw new BizException('Data di tahap '.$r->status.' sudah dikunci.');
        }
        $data = $r?->data ?? [];
        foreach ($m->fields as $f) {
            if ($public && ! $f['publik']) {
                $data[$f['key']] = static::clean($f, static::initial($f), false);

                continue;
            }
            if ($f['jenis'] === 'rumus' || (! array_key_exists($f['key'], $in) && $r)) {
                continue;
            }
            $data[$f['key']] = static::clean($f, array_key_exists($f['key'], $in) ? $in[$f['key']] : static::initial($f));
        }
        $data = static::compute($m->fields, array_intersect_key($data, array_flip(array_column($m->fields, 'key'))));

        return DB::transaction(function () use ($m, $r, $data, $source) {
            $head = ['data' => $data, 'title' => static::title($m, $data)];
            if ($r) {
                $r->update($head + ['search' => static::words($m, $data, $r->number)]);

                return $r;
            }
            $lock = StudioModule::whereKey($m->id)->lockForUpdate()->firstOrFail();
            $n = $lock->last_number + 1;
            StudioModule::whereKey($m->id)->update(['last_number' => $n]);
            $number = $m->prefix.'-'.str_pad((string) $n, 4, '0', STR_PAD_LEFT);

            return StudioRecord::create($head + ['studio_module_id' => $m->id, 'app' => $m->slug, 'number' => $number, 'status' => $m->statuses[0]['nama'] ?? null, 'search' => static::words($m, $data, $number), 'source' => $source, 'user_id' => auth()->id()]);
        });
    }

    public static function initial(array $f): mixed
    {
        $v = $f['bawaan'] ?? null;

        return match (true) {
            $v === null => null,
            $f['jenis'] === 'tanggal' => Str::lower($v) === 'hari ini' ? now()->format('Y-m-d') : $v,
            $f['jenis'] === 'waktu' => Str::lower($v) === 'sekarang' ? now()->format('Y-m-d H:i') : $v,
            $f['jenis'] === 'ya_tidak' => in_array(Str::lower($v), ['ya', '1', 'true'], true),
            default => $v,
        };
    }

    protected static function clean(array $f, mixed $v, bool $check = true): mixed
    {
        $bad = fn (string $why) => throw new BizException($f['label'].' '.$why);
        if ($v === null || $v === '' || $v === []) {
            $check && $f['wajib'] && $bad('wajib diisi.');

            return $f['jenis'] === 'ya_tidak' ? false : ($f['jenis'] === 'tabel' || $f['jenis'] === 'banyak' ? [] : null);
        }
        $day = function (string $format, string $text) use ($v, $bad) {
            $t = is_scalar($v) ? strtotime((string) $v) : false;

            return $t ? date($format, $t) : $bad($text);
        };

        return match ($f['jenis']) {
            'teks' => is_scalar($v) ? mb_substr(trim((string) $v), 0, 255) : $bad('tidak sah.'),
            'paragraf' => is_scalar($v) ? mb_substr((string) $v, 0, 20000) : $bad('tidak sah.'),
            'angka', 'uang', 'persen' => is_numeric($v) && abs((float) $v) < 1e15 ? round((float) $v, 4) : $bad('harus berupa angka.'),
            'tanggal' => $day('Y-m-d', 'bukan tanggal yang sah.'), 'waktu' => $day('Y-m-d H:i', 'bukan tanggal yang sah.'), 'jam' => $day('H:i', 'bukan jam yang sah.'),
            'ya_tidak' => filter_var($v, FILTER_VALIDATE_BOOLEAN),
            'pilihan' => in_array($v, $f['pilihan'], true) ? $v : $bad('tidak ada di pilihan.'),
            'banyak' => is_array($v) && ! array_diff($v, $f['pilihan']) ? array_values(array_unique($v)) : $bad('tidak ada di pilihan.'),
            'data' => static::find($f['tujuan'], (int) $v) ? (int) $v : $bad('tidak ditemukan.'),
            'foto', 'berkas' => static::file($f, $v),
            'tabel' => array_map(function ($row) use ($f) {
                $out = [];
                foreach ($f['kolom'] as $c) {
                    $c['jenis'] === 'rumus' || $out[$c['key']] = static::clean($c, ((array) $row)[$c['key']] ?? null);
                }

                return $out;
            }, array_slice(array_values((array) $v), 0, 500)),
        };
    }

    /** Alamat berkas hanya boleh menunjuk folder Studio milik perusahaan ini. */
    protected static function file(array $f, mixed $v): string
    {
        $v = is_array($v) ? reset($v) : $v;
        $ok = is_string($v) && str_starts_with($v, 'studio/'.Tenant::id().'/') && ! str_contains($v, '..') && Storage::disk('local')->exists($v);
        $ok || throw new BizException($f['label'].' tidak ditemukan. Unggah lagi.');

        return $v;
    }

    /** Menghitung semua rumus dari isian. Rumus yang gagal dihitung menjadi nol supaya datanya tetap bisa dibuka. */
    public static function compute(array $fields, array $data): array
    {
        $calc = fn (string $formula, array $vars) => rescue(function () use ($formula, $vars) {
            $v = Rumus::hitung($formula, $vars);

            return is_float($v) ? (is_finite($v) ? round($v, 4) : 0) : $v;
        }, 0, false);
        $vars = [];
        foreach ($fields as $f) {
            $k = $f['key'];
            if ($f['jenis'] === 'tabel') {
                $sums = [];
                foreach ($data[$k] ?? [] as $i => $row) {
                    $row = (array) $row;
                    $line = [];
                    foreach ($f['kolom'] as $c) {
                        $c['jenis'] === 'rumus' && $row[$c['key']] = $calc($c['rumus'], $line);
                        $line[$c['key']] = $row[$c['key']] ?? (in_array($c['jenis'], self::NUMERIC, true) ? 0 : '');
                        in_array($c['jenis'], self::NUMERIC, true) && $sums[$c['key']] = ($sums[$c['key']] ?? 0) + (is_numeric($line[$c['key']]) ? (float) $line[$c['key']] : 0);
                    }
                    $data[$k][$i] = $row;
                }
                $vars[$k.'_baris'] = count($data[$k] ?? []);
                foreach ($f['kolom'] as $c) {
                    in_array($c['jenis'], self::NUMERIC, true) && $vars[$k.'_'.$c['key']] = $sums[$c['key']] ?? 0;
                }

                continue;
            }
            $f['jenis'] === 'rumus' && $data[$k] = $calc($f['rumus'], $vars);
            $v = $data[$k] ?? null;
            is_array($v) || $vars[$k] = $v ?? (in_array($f['jenis'], self::NUMERIC, true) ? 0 : '');
        }

        return $data;
    }

    protected static function title(StudioModule $m, array $data): ?string
    {
        foreach ($m->fields as $f) {
            if (in_array($f['jenis'], ['teks', 'data', 'pilihan'], true) && filled($data[$f['key']] ?? null)) {
                return mb_substr(static::show($f, $data[$f['key']]), 0, 200);
            }
        }

        return null;
    }

    protected static function words(StudioModule $m, array $data, string $number): string
    {
        $out = [$number];
        foreach ($m->fields as $f) {
            in_array($f['jenis'], ['foto', 'berkas', 'ya_tidak', 'tabel'], true) || $out[] = static::show($f, $data[$f['key']] ?? null);
        }

        return mb_substr(mb_strtolower(implode(' ', array_filter($out, 'filled'))), 0, 5000);
    }

    protected static function target(string $to): array
    {
        if (str_starts_with($to, 'studio:')) {
            return [StudioRecord::class, 'title', fn ($q) => $q->where('studio_module_id', (int) substr($to, 7))];
        }

        return $to === 'pengguna' ? [User::class, 'name', fn ($q) => $q->whereHas('companies', fn ($c) => $c->where('companies.id', Tenant::id()))] : [self::LINKS[$to][1] ?? throw new BizException('Sumber data tidak dikenal.'), self::LINKS[$to][2], null];
    }

    public static function find(string $to, int $id): ?Model
    {
        [$class, , $scope] = static::target($to);

        return $class::query()->when($scope, $scope)->find($id);
    }

    /** @return array<int, string> */
    public static function lookup(string $to, string $q = '', int $limit = 30): array
    {
        [$class, $name, $scope] = static::target($to);

        return $class::query()->when($scope, $scope)->when($q !== '', fn ($x) => $x->whereLike($name, "%$q%"))->orderBy($name)->limit($limit)->get()->mapWithKeys(fn ($r) => [$r->getKey() => static::linkLabel($r, $name)])->all();
    }

    protected static function linkLabel(Model $r, string $name): string
    {
        return $r instanceof StudioRecord ? trim($r->number.' '.$r->title) : (string) ($r->{$name} ?: '#'.$r->getKey());
    }

    /** Isian menjadi teks untuk daftar, cetakan, dan ekspor. */
    public static function show(array $f, mixed $v): string
    {
        if ($v === null || $v === '' || $v === []) {
            return $f['jenis'] === 'ya_tidak' ? 'Tidak' : '';
        }

        return match ($f['jenis']) {
            'uang' => Rp::f($v), 'angka' => Rp::n($v, 4), 'persen' => Rp::n($v).'%',
            'rumus' => is_bool($v) ? ($v ? 'Ya' : 'Tidak') : (is_numeric($v) ? (($f['uang'] ?? false) ? Rp::f($v) : Rp::n($v, 4)) : (string) $v),
            'tanggal' => Carbon::parse($v)->format('d/m/Y'), 'waktu' => Carbon::parse($v)->format('d/m/Y H:i'),
            'ya_tidak' => $v ? 'Ya' : 'Tidak', 'banyak' => implode(', ', (array) $v), 'foto', 'berkas' => 'Ada berkas', 'tabel' => count($v).' baris',
            'data' => once(fn () => ($r = static::find($f['tujuan'], (int) $v)) ? static::linkLabel($r, static::target($f['tujuan'])[1]) : 'Sudah dihapus'),
            default => (string) $v,
        };
    }

    /** Isi satu kolom JSON sebagai SQL, seragam di SQLite, MySQL, dan PostgreSQL. Kode kolom sudah dibatasi huruf kecil, angka, dan garis bawah. */
    public static function sql(string $key, bool $number = false): string
    {
        preg_match('/^[a-z][a-z0-9_]{0,40}$/', $key) || throw new BizException('Kolom tidak dikenal.');

        return match (DB::getDriverName()) {
            'pgsql' => $number ? "cast(nullif(data->>'$key', '') as decimal(30, 6))" : "data->>'$key'",
            'sqlite' => "cast(json_extract(data, '$.\"$key\"') as ".($number ? 'real' : 'text').')',
            default => $number ? "cast(nullif(json_unquote(json_extract(data, '$.\"$key\"')), 'null') as decimal(30, 6))" : "nullif(json_unquote(json_extract(data, '$.\"$key\"')), 'null')",
        };
    }

    // ---- Tahap ----

    public static function state(StudioModule $m, ?string $name): ?array
    {
        return collect($m->statuses)->firstWhere('nama', $name);
    }

    public static function locked(StudioModule $m, StudioRecord $r): bool
    {
        return (bool) (static::state($m, $r->status)['kunci'] ?? false);
    }

    /** Tahap yang boleh dituju pengguna ini. */
    public static function nextStates(StudioModule $m, StudioRecord $r): array
    {
        if (! static::can($m, 'ubah') || (static::locked($m, $r) && ! static::designer())) {
            return [];
        }
        $role = Perm::role()?->id;

        return array_values(array_filter($m->statuses ?? [], fn ($s) => $s['nama'] !== $r->status && (! $s['peran'] || static::designer() || in_array($role, $s['peran'], true))));
    }

    public static function move(StudioModule $m, StudioRecord $r, string $to): void
    {
        in_array($to, array_column(static::nextStates($m, $r), 'nama'), true) || throw new BizException('Peran Anda tidak boleh memindahkan data ini ke tahap '.$to.'.');
        $r->update(['status' => $to]);
    }

    public static function remove(StudioModule $m, StudioRecord $r): void
    {
        static::must($m, 'ubah');
        static::locked($m, $r) && ! static::designer() && throw new BizException('Data di tahap '.$r->status.' sudah dikunci.');
        $r->delete();
    }

    public static function removeModule(StudioModule $m): void
    {
        Perm::authorize('studio', 'hapus');
        $m->records()->exists() && throw new BizException('Aplikasi ini masih berisi data. Nonaktifkan saja bila tidak dipakai lagi.');
        StudioModule::whereKeyNot($m->id)->get()->contains(fn ($x) => str_contains(json_encode($x->fields), '"studio:'.$m->id.'"')) && throw new BizException('Aplikasi ini masih dihubungkan dari aplikasi lain.');
        $m->delete();
    }

    /** Ringkasan per kelompok: jumlah data atau jumlah satu kolom angka. */
    public static function summary(StudioModule $m, string $by, ?string $sum = null, ?string $from = null, ?string $to = null): array
    {
        $fields = collect($m->fields)->keyBy('key');
        $group = $fields[$by] ?? null;
        $num = $sum ? ($fields[$sum] ?? null) : null;
        $out = [];
        StudioRecord::where('studio_module_id', $m->id)->when($from, fn ($q) => $q->where('created_at', '>=', $from.' 00:00:00'))->when($to, fn ($q) => $q->where('created_at', '<=', $to.' 23:59:59'))->select(['id', 'status', 'data', 'created_at'])->lazyById(500)->each(function ($r) use (&$out, $by, $group, $num) {
            $v = $group ? ($r->data[$by] ?? null) : null;
            $label = match (true) {
                $by === '_tahap' => $r->status ?? 'Tanpa tahap', ! $group => $r->created_at->format('Y-m'),
                in_array($group['jenis'], ['tanggal', 'waktu'], true) => $v ? substr($v, 0, 7) : 'Kosong', default => static::show($group, $v) ?: 'Kosong',
            };
            $out[$label] ??= ['nama' => $label, 'jumlah' => 0, 'nilai' => 0];
            $out[$label]['jumlah']++;
            $num && $out[$label]['nilai'] += is_numeric($x = $r->data[$num['key']] ?? 0) ? (float) $x : 0;
        });
        preg_match('/^\d{4}-\d\d$/', (string) array_key_first($out)) ? ksort($out) : uasort($out, fn ($a, $b) => [$b['nilai'], $b['jumlah']] <=> [$a['nilai'], $a['jumlah']]);

        return array_values($out);
    }
}
