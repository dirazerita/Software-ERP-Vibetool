<?php

namespace App\Filament\Pages\Akuntansi;

use App\Erp\Act;
use App\Erp\ReportPage;
use App\Services\BookService;
use App\Support\Perm;
use App\Support\Rp;
use App\Support\Tenant;
use Filament\Forms\Components\TextInput;

class RekonsiliasiFiskal extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-receipt-percent';

    protected static ?string $slug = 'rekonsiliasi-fiskal';

    public static ?string $module = 'akuntansi';

    public static ?string $cluster_ = 'Standar akuntansi';

    public static int $order = 64;

    public static string $label = 'Rekonsiliasi fiskal';

    protected array $uses = [];

    protected string $note = 'Bantu hitung PPh badan. Periksa lagi bersama konsultan pajak sebelum melapor.';

    public function choices(): array
    {
        $y = (int) now()->format('Y');

        return array_combine(range($y, $y - 4), range($y, $y - 4));
    }

    public function choiceLabel(): string
    {
        return 'Tahun pajak';
    }

    protected function year(): int
    {
        return isset($this->choices()[(int) $this->pilihan]) ? (int) $this->pilihan : (int) now()->format('Y');
    }

    protected function getHeaderActions(): array
    {
        return [
            Act::make('catat', 'Catat pajak di buku', 'heroicon-m-book-open', fn () => BookService::postTax($this->year()), null, 'primary', [], 'Pajak tahun ini dan pajak tangguhannya dicatat sebagai jurnal di buku utama. Bila angkanya berubah, jalankan lagi; yang dicatat hanya selisihnya.')->visible(fn () => Perm::can('akuntansi', 'proses')),
            Act::make('rugi', 'Isi kompensasi rugi', 'heroicon-m-pencil', function (array $data) {
                $c = Tenant::require();
                $c->saveSettings(['tax.loss_'.$this->year() => (float) $data['rugi']]);
                Tenant::set($c->refresh());
            }, 'Tersimpan.', 'gray', [TextInput::make('rugi')->label('Sisa rugi fiskal tahun-tahun lalu yang masih boleh dipakai')->numeric()->minValue(0)->required()->default(fn () => Tenant::setting('tax.loss_'.$this->year(), 0))])->visible(fn () => Perm::can('akuntansi', 'proses')),
            ...parent::getHeaderActions(),
        ];
    }

    public function tables(): array
    {
        $f = BookService::fiscal($this->year());
        $rows = [static::row(['Laba komersial sebelum pajak', $f['sebelum_pajak']], true)];
        $f['beda_tetap'] && $rows[] = static::row(['Beda tetap', ''], true);
        foreach ($f['beda_tetap'] as $b) {
            $rows[] = static::row(['   '.$b['nama'], $b['nilai']], false, BukuBesar::getUrl(['akun' => $b['id'], 'dari' => $f['tahun'].'-01-01', 'sampai' => $f['tahun'].'-12-31']));
        }
        $rows[] = static::row(['Beda waktu dari buku fiskal'.($f['buku'] ? '' : ' (buku fiskal belum dibuat)'), $f['beda_waktu']]);
        $rows[] = static::row(['Laba fiskal', $f['laba_fiskal']], true);
        $rows[] = static::row(['Kompensasi rugi dipakai', -$f['rugi_dipakai']]);
        $rows[] = static::row(['Penghasilan kena pajak, dibulatkan ke ribuan', $f['pkp']], true);
        $rows[] = static::row(['   Bagian yang mendapat tarif separuh (pasal 31E)', $f['fasilitas']]);
        $rows[] = static::row(['PPh badan terutang, tarif '.Rp::n($f['tarif'], 1).'%', $f['pph']], true);
        $rows[] = static::row(['PPh yang sudah dipotong atau dibayar di muka', -$f['kredit']]);
        $rows[] = static::row([$f['kurang'] >= 0 ? 'Kurang bayar (PPh 29)' : 'Lebih bayar', abs($f['kurang'])], true);
        $rows[] = static::row(['Pajak tangguhan sampai akhir tahun'.($f['tangguhan'] < 0 ? ' (liabilitas)' : ' (aset)'), abs($f['tangguhan'])]);
        $rows[] = static::row(['Beban pajak yang sudah tercatat', $f['sudah_dicatat']]);

        return [['judul' => 'Rekonsiliasi fiskal '.$f['tahun'], 'kolom' => ['Uraian', 'Jumlah'], 'kanan' => [false, true], 'baris' => $rows]];
    }
}
