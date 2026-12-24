<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\Bom;
use App\Models\Configuration;
use App\Models\Configurator;
use App\Models\Document;
use App\Models\Product;
use App\Models\WorkCenter;
use App\Support\Once;
use App\Support\Rp;
use App\Support\Rumus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Konfigurator produk (CPQ): jawaban pelanggan menjadi harga, bahan, proses, penawaran, lalu perintah produksi. */
class ConfiguratorService
{
    /** Periksa rumus saat aturan disimpan, supaya salah tulis ketahuan sebelum dipakai jualan. */
    public static function check(array $data): array
    {
        $codes = array_map(fn ($q) => strtolower(trim((string) ($q['kode'] ?? ''))), array_values($data['questions'] ?? []));
        try {
            foreach ($codes as $c) {
                if (! preg_match('/^[a-z_][a-z0-9_]*$/', $c)) {
                    throw new BizException("Kode \"$c\" hanya boleh huruf kecil, angka, dan garis bawah.");
                }
            }
            if (count($codes) !== count(array_unique($codes))) {
                throw new BizException('Ada kode pertanyaan yang sama.');
            }
            $names = [...$codes, 'harga_dasar', 'harga_pilihan'];
            Rumus::periksa($data['price_formula'] ?? null, $names);
            foreach (['rules' => ['bila'], 'components' => ['jumlah', 'bila'], 'operations' => ['menit', 'bila']] as $key => $cols) {
                foreach ($data[$key] ?? [] as $row) {
                    foreach ($cols as $col) {
                        Rumus::periksa($row[$col] ?? null, $names);
                    }
                }
            }
            foreach ($data['options'] ?? [] as $o) {
                in_array(strtolower(trim((string) $o['kode'])), $codes, true) || throw new BizException("Jawaban {$o['nama']} memakai kode pertanyaan yang tidak ada.");
            }
        } catch (BizException $e) {
            throw ValidationException::withMessages(['data.name' => $e->getMessage()]);
        }
        $lower = fn (array $rows) => array_map(fn ($r) => ['kode' => strtolower(trim((string) $r['kode']))] + $r, $rows);
        $data['questions'] = array_values($lower($data['questions'] ?? []));
        $data['options'] = array_values($lower($data['options'] ?? []));

        return $data;
    }

    public static function choices(Configurator $c, string $code): array
    {
        return array_values(array_filter($c->options ?? [], fn ($o) => $o['kode'] === $code));
    }

    public static function defaults(Configurator $c): array
    {
        $out = [];
        foreach ($c->questions ?? [] as $q) {
            $out[$q['kode']] = match ($q['jenis']) {
                'angka' => (float) ($q['awal'] ?? $q['min'] ?? 0),
                'ya' => in_array(strtolower((string) ($q['awal'] ?? '')), ['ya', '1'], true),
                default => ($q['awal'] ?? '') ?: (static::choices($c, $q['kode'])[0]['nama'] ?? null),
            };
        }

        return $out;
    }

    /**
     * Hitung satu konfigurasi. Semua angka dari server; yang dari layar hanya jawabannya.
     *
     * @return array{galat: string[], harga: float, biaya: float, bahan: array, proses: array, ringkas: string, jawaban: array}
     */
    public static function evaluate(Configurator $c, array $answers): array
    {
        $vars = $clean = $text = $errors = [];
        $extra = 0.0;
        foreach ($c->questions ?? [] as $q) {
            $v = $answers[$q['kode']] ?? null;
            if ($q['jenis'] === 'angka') {
                $v = is_numeric($v) ? (float) $v : null;
                if ($v === null || (is_numeric($q['min'] ?? null) && $v < $q['min']) || (is_numeric($q['maks'] ?? null) && $v > $q['maks'])) {
                    $errors[] = $q['tanya'].': isi angka'.(is_numeric($q['min'] ?? null) ? ' mulai '.Rp::n($q['min']) : '').(is_numeric($q['maks'] ?? null) ? ' sampai '.Rp::n($q['maks']) : '').'.';
                }
                $text[] = $q['tanya'].' '.Rp::n((float) $v);
                $v ??= 0.0;
            } elseif ($q['jenis'] === 'ya') {
                $v = (bool) $v;
                $v && $text[] = $q['tanya'];
                $extra += $v ? (float) (static::choices($c, $q['kode'])[0]['harga'] ?? 0) : 0;
            } else {
                $o = collect(static::choices($c, $q['kode']))->firstWhere('nama', $v);
                $o || $errors[] = 'Pilih '.$q['tanya'].'.';
                $extra += (float) ($o['harga'] ?? 0);
                $v = (string) ($o['nama'] ?? '');
                $text[] = $q['tanya'].' '.$v;
            }
            $vars[$q['kode']] = $clean[$q['kode']] = $v;
        }
        $out = ['galat' => $errors, 'harga' => 0.0, 'biaya' => 0.0, 'bahan' => [], 'proses' => [], 'ringkas' => implode(', ', $text), 'jawaban' => $clean];
        if ($errors) {
            return $out;
        }
        $vars += ['harga_dasar' => (float) $c->base_price, 'harga_pilihan' => $extra];
        foreach ($c->rules ?? [] as $r) {
            Rumus::benar($r['bila'] ?? null, $vars, false) && $out['galat'][] = $r['pesan'];
        }
        $out['harga'] = max(0, round(Rumus::angka($c->price_formula, $vars, $c->base_price + $extra), 2));
        foreach ($c->components ?? [] as $r) {
            $qty = Rumus::benar($r['bila'] ?? null, $vars) ? round(Rumus::angka($r['jumlah'], $vars), 4) : 0;
            if ($qty > 0 && $p = Product::find($r['product_id'])) {
                $out['bahan'][] = ['product_id' => $p->id, 'nama' => $p->name, 'qty' => $qty, 'biaya' => round($qty * $p->cost, 2)];
            }
        }
        foreach ($c->operations ?? [] as $r) {
            $minutes = Rumus::benar($r['bila'] ?? null, $vars) ? round(Rumus::angka($r['menit'], $vars), 2) : 0;
            if ($minutes > 0 && $w = WorkCenter::find($r['work_center_id'])) {
                $out['proses'][] = ['work_center_id' => $w->id, 'nama' => $r['nama'], 'pusat' => $w->name, 'menit' => $minutes, 'biaya' => round($minutes / 60 * ($w->cost_per_hour + $w->overhead_per_hour), 2)];
            }
        }
        $out['biaya'] = round(array_sum(array_column($out['bahan'], 'biaya')) + array_sum(array_column($out['proses'], 'biaya')), 2);

        return $out;
    }

    public static function save(Configurator $c, array $answers, float $qty, ?int $partnerId): Configuration
    {
        $r = static::evaluate($c, $answers);
        if ($r['galat']) {
            throw new BizException($r['galat'][0]);
        }
        if ($qty <= 0) {
            throw new BizException('Jumlah barang harus lebih dari nol.');
        }

        return Configuration::create(['configurator_id' => $c->id, 'partner_id' => $partnerId, 'answers' => $r['jawaban'], 'summary' => $r['ringkas'], 'qty' => $qty, 'price' => $r['harga'], 'cost' => $r['biaya'], 'materials' => $r['bahan'], 'steps' => $r['proses'], 'user_id' => auth()->id()]);
    }

    /** Masukkan ke penawaran draf baru. */
    public static function quote(Configurator $c, array $answers, float $qty, int $partnerId): Document
    {
        return DB::transaction(function () use ($c, $answers, $qty, $partnerId) {
            $x = static::save($c, $answers, $qty, $partnerId);
            $doc = DocumentService::create('penawaran', ['partner_id' => $partnerId, 'meta' => ['konfigurasi' => [$x->id]]], [['product_id' => $c->product_id, 'description' => $c->name.': '.$x->summary, 'qty' => $qty, 'price' => $x->price, 'discount' => 0]]);
            $x->update(['document_id' => $doc->id, 'status' => 'ditawarkan']);

            return $doc;
        });
    }

    /** Produk khusus, BOM, dan perintah produksi dari hasil konfigurasi. */
    public static function produce(Configuration $x): string
    {
        return Once::run($x, function () use ($x) {
            if ($x->production_order_id) {
                throw new BizException('Perintah produksinya sudah dibuat.');
            }
            if (! $x->materials) {
                throw new BizException('Aturan konfigurator ini belum punya bahan.');
            }
            $base = $x->configurator->product;
            $product = Product::create(collect($base->getAttributes())->only(['category_id', 'unit_id', 'tax_id', 'valuation'])->all() + ['sku' => $base->sku.'-K'.$x->id, 'name' => mb_substr($x->configurator->name.' ('.$x->summary.')', 0, 250), 'type' => 'stok', 'sale_price' => $x->price, 'is_manufactured' => true, 'is_purchased' => false, 'tracking' => 'tidak', 'description' => $x->summary]);
            $bom = Bom::create(['product_id' => $product->id, 'qty' => 1, 'notes' => 'Dari konfigurasi '.$x->number]);
            foreach ($x->materials as $m) {
                $bom->lines()->create(['product_id' => $m['product_id'], 'qty' => $m['qty']]);
            }
            foreach ($x->steps ?? [] as $i => $s) {
                $bom->operations()->create(['work_center_id' => $s['work_center_id'], 'name' => $s['nama'], 'sequence' => $i + 1, 'minutes' => $s['menit']]);
            }
            $order = ProductionService::create(['product_id' => $product->id, 'bom_id' => $bom->id, 'qty' => $x->qty, 'due_date' => $x->document?->due_date, 'notes' => $x->summary]);
            $x->update(['product_id' => $product->id, 'bom_id' => $bom->id, 'production_order_id' => $order->id, 'status' => 'diproduksi']);

            return 'Perintah produksi '.$order->number.' dibuat.';
        });
    }
}
