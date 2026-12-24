<?php

namespace App\Filament\Pages\Lingkungan;

use App\Erp\ReportPage;
use App\Models\Product;
use App\Services\CarbonService;

class KarbonProduk extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cube-transparent';

    protected static ?string $slug = 'karbon-produk';

    public static ?string $module = 'lingkungan';

    public static ?string $cluster_ = 'Emisi karbon';

    public static int $order = 11;

    public static string $label = 'Jejak karbon produk';

    protected array $uses = [];

    protected string $note = 'Dihitung dari BOM, emisi tiap bahan, dan listrik mesin. Isi emisi bahan di Produk dan pemakaian listrik di Pusat kerja.';

    public function tables(): array
    {
        $rows = [];
        foreach (Product::with('unit')->where('is_manufactured', true)->orderBy('name')->limit(500)->get() as $p) {
            if ($x = CarbonService::product($p)) {
                $rows[] = static::row([$p->name, $p->unit?->name, round($x['bahan'], 3), round($x['energi'], 3), round($x['total'], 3), $x['kurang'] ? 'Belum lengkap: '.implode(', ', array_slice($x['kurang'], 0, 3)) : 'Lengkap']);
            }
        }

        return [['judul' => 'Emisi per satuan produk (kg CO2e)', 'kolom' => ['Produk', 'Satuan', 'Bahan', 'Listrik mesin', 'Jumlah', 'Data'], 'kanan' => [false, false, true, true, true, false], 'baris' => $rows]];
    }
}
