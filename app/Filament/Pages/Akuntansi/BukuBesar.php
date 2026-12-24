<?php

namespace App\Filament\Pages\Akuntansi;

use App\Erp\ReportPage;
use App\Filament\Resources\Akuntansi\JournalResource;
use App\Models\Account;
use App\Services\FinancialReports;
use Livewire\Attributes\Url;

class BukuBesar extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-book-open';

    protected static ?string $slug = 'buku-besar';

    public static ?string $module = 'akuntansi';

    public static ?string $cluster_ = 'Laporan keuangan';

    public static int $order = 74;

    public static string $label = 'Buku besar';

    protected array $uses = ['tanggal', 'dimensi', 'pilihan'];

    #[Url]
    public ?string $akun = null;

    public function mount(): void
    {
        $this->pilihan = $this->akun ?? $this->pilihan ?? (string) Account::where('subtype', 'kas')->value('id');
        parent::mount();
    }

    public function choiceLabel(): string
    {
        return 'Akun';
    }

    public function choices(): array
    {
        return Account::where('is_group', false)->orderBy('code')->get()->mapWithKeys(fn ($a) => [$a->id => $a->code.' '.$a->name])->all();
    }

    public function tables(): array
    {
        $account = Account::find((int) $this->pilihan);
        if (! $account) {
            return [];
        }
        $l = FinancialReports::ledger($account->id, $this->dari, $this->sampai, $this->filters());
        $out = [static::row(['', '', 'Saldo awal', '', '', '', $l['awal']], true)];
        foreach ($l['baris'] as $r) {
            $out[] = static::row([$r['tanggal'], $r['nomor'], $r['keterangan'], $r['mitra'], $r['debit'] ?: '', $r['kredit'] ?: '', $r['saldo']], false, JournalResource::getUrl('view', ['record' => $r['jurnal']]));
        }
        $out[] = static::row(['', '', 'Saldo akhir', '', '', '', $l['akhir']], true);

        return [['judul' => $account->code.' '.$account->name, 'kolom' => ['Tanggal', 'Jurnal', 'Keterangan', 'Mitra', 'Debit', 'Kredit', 'Saldo'], 'kanan' => [false, false, false, false, true, true, true], 'baris' => $out]];
    }
}
