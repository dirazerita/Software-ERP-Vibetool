<?php

namespace App\Filament\Pages\Akuntansi;

use App\Erp\ReportPage;
use App\Services\FinancialReports;

class RekapPpn extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-receipt-percent';

    protected static ?string $slug = 'rekap-ppn';

    public static ?string $module = 'akuntansi';

    public static ?string $cluster_ = 'Pajak';

    public static int $order = 76;

    public static string $label = 'Rekap PPN';

    protected array $uses = ['sampai'];

    protected string $note = 'Masa pajak diambil dari bulan tanggal yang dipilih. Untuk impor ke Coretax, buka daftar Faktur, pilih fakturnya, lalu Ekspor XML Coretax.';

    public function tables(): array
    {
        $v = FinancialReports::vat(substr($this->sampai, 0, 7));
        $rows = fn (array $list) => array_map(fn ($r) => static::row([$r['tanggal'], $r['nomor'], $r['mitra'], $r['npwp'], $r['faktur_pajak'], $r['dpp'], $r['ppn']]), $list);
        $head = ['Tanggal', 'Nomor', 'Mitra', 'NPWP', 'Faktur pajak', 'DPP', 'PPN'];
        $right = [false, false, false, false, false, true, true];

        return [
            ['judul' => 'Pajak keluaran', 'kolom' => $head, 'kanan' => $right, 'baris' => [...$rows($v['keluaran']), static::row(['Jumlah', '', '', '', '', array_sum(array_column($v['keluaran'], 'dpp')), $v['total_keluaran']], true)]],
            ['judul' => 'Pajak masukan', 'kolom' => $head, 'kanan' => $right, 'baris' => [...$rows($v['masukan']), static::row(['Jumlah', '', '', '', '', array_sum(array_column($v['masukan'], 'dpp')), $v['total_masukan']], true)]],
            ['judul' => 'Ringkasan', 'kolom' => ['Uraian', 'Nilai'], 'kanan' => [false, true], 'baris' => [static::row([$v['kurang_bayar'] >= 0 ? 'PPN kurang bayar' : 'PPN lebih bayar', abs($v['kurang_bayar'])], true)]],
        ];
    }
}
