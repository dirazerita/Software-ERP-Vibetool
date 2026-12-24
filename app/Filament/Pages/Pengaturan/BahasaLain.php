<?php

namespace App\Filament\Pages\Pengaturan;

use App\Erp\Act;
use App\Erp\ErpPage;
use App\Erp\Exporter;
use App\Services\LanguageService;
use App\Support\Kamus;
use App\Support\Perm;
use App\Support\Tenant;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\Facades\Storage;

class BahasaLain extends ErpPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-language';

    protected static ?string $slug = 'bahasa';

    public static ?string $module = 'pengaturan';

    public static ?string $cluster_ = 'Organisasi';

    public static int $order = 12;

    public static string $label = 'Bahasa';

    protected string $view = 'erp.bahasa';

    /** Semua orang boleh memilih bahasa; hanya pengelola yang bisa menambahnya. */
    public static function canAccess(): bool
    {
        return auth()->check();
    }

    public function unduh(?string $code = null)
    {
        abort_unless(Perm::can('pengaturan', 'ubah'), 403);
        $code = $code && isset(LanguageService::all()[$code]) ? $code : null;

        // Judul kolom dibuat tetap karena dibaca lagi saat diunggah.
        return response()->streamDownload(function () use ($code) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Bahasa Indonesia', 'English', 'Terjemahan'], ',', '"', '');
            foreach (LanguageService::sheet($code) as $row) {
                fputcsv($out, array_map(Exporter::safe(...), $row), ',', '"', '');
            }
            fclose($out);
        }, 'terjemahan-'.($code ?? 'baru').'.csv');
    }

    protected function getHeaderActions(): array
    {
        return [
            Act::make('unggah', 'Unggah terjemahan', 'heroicon-m-arrow-up-tray', function (array $data) {
                $r = LanguageService::import($data['kode'], $data['nama'], $data['dasar'], Storage::disk('local')->path($data['berkas']));
                Storage::disk('local')->delete($data['berkas']);

                return $r['terisi'].' teks tersimpan, '.$r['dilewati'].' dilewati.';
            }, null, 'primary', [
                TextInput::make('nama')->label('Nama bahasa')->placeholder('Basa Jawa')->required()->maxLength(40), TextInput::make('kode')->label('Kode')->placeholder('jv')->required()->regex('/^[a-z]{2,8}$/')->helperText('2 sampai 8 huruf kecil. Kode yang sama memperbarui bahasa yang sudah ada.'),
                Select::make('dasar')->label('Teks yang belum diterjemahkan memakai')->options(Kamus::BAHASA)->default('id')->required()->selectablePlaceholder(false),
                FileUpload::make('berkas')->label('Berkas CSV')->disk('local')->directory('impor')->acceptedFileTypes(['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'])->maxSize(5120)->required(),
            ])->visible(fn () => Perm::can('pengaturan', 'ubah')),
        ];
    }

    public function hapus(string $code): void
    {
        Act::try(fn () => LanguageService::remove($code));
    }

    protected function getViewData(): array
    {
        return ['pilihan' => Kamus::pilihan(), 'sendiri' => LanguageService::all(), 'boleh' => Perm::can('pengaturan', 'ubah'), 'total' => count(json_decode((string) file_get_contents(lang_path('kamus/en.json')), true)), 'awalan' => 'k'.Tenant::id().'_'];
    }
}
