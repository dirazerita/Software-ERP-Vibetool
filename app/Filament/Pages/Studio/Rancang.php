<?php

namespace App\Filament\Pages\Studio;

use App\Erp\Act;
use App\Erp\ErpPage;
use App\Erp\StudioForm;
use App\Exceptions\BizException;
use App\Models\Role;
use App\Models\StudioModule;
use App\Services\StudioService;
use App\Support\Perm;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Url;

class Rancang extends ErpPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-pencil-square';

    protected static ?string $slug = 'studio';

    public static ?string $module = 'studio';

    public static int $order = 2;

    public static string $label = 'Rancang aplikasi';

    protected static string $need = 'ubah';

    protected string $view = 'erp.rancang';

    #[Url]
    public ?int $a = null;

    public bool $baru = false;

    public ?array $data = [];

    public ?array $coba = [];

    public function mount(): void
    {
        $this->a && $this->buka(StudioModule::findOrFail($this->a));
    }

    protected function app(): ?StudioModule
    {
        return $this->a ? StudioModule::find($this->a) : null;
    }

    protected function buka(StudioModule $m): void
    {
        $this->a = $m->id;
        $this->baru = false;
        $this->isi($m->only(['name', 'icon', 'description', 'prefix', 'fields', 'statuses', 'access', 'public_form', 'public_note', 'is_active']));
    }

    protected function isi(array $d): void
    {
        $this->form->fill($d + ['is_active' => true, 'icon' => 'heroicon-o-squares-2x2']);
        $this->coba = [];
    }

    public function mulai(string $dari = ''): void
    {
        $this->a = null;
        $this->baru = true;
        $this->isi(StudioService::templates()[$dari] ?? ['fields' => [['label' => 'Judul', 'jenis' => 'teks', 'wajib' => true, 'tabel' => true]], 'statuses' => []]);
    }

    public function daftar(): void
    {
        $this->a = null;
        $this->baru = false;
    }

    protected function kolom(bool $dalam = false): array
    {
        $jenis = $dalam ? array_intersect_key(StudioService::TYPES, array_flip(StudioService::LINE_TYPES)) : StudioService::TYPES;
        $is = fn (string ...$t) => fn (Get $get) => in_array($get('jenis'), $t, true);

        return array_values(array_filter([
            TextInput::make('label')->label('Nama kolom')->required()->maxLength(80)->live(onBlur: true),
            Select::make('jenis')->label('Jenis')->options($jenis)->required()->live()->default('teks'),
            TagsInput::make('pilihan')->label('Pilihan')->placeholder('Ketik lalu Enter')->live()->visible($is('pilihan', 'banyak')),
            Select::make('tujuan')->label('Sumber data')->options(fn () => StudioService::linkOptions())->live()->visible($is('data')),
            TextInput::make('rumus')->label('Rumus')->maxLength(500)->live(onBlur: true)->visible($is('rumus'))->helperText($dalam ? 'Misalnya jumlah * harga' : 'Misalnya harga * jumlah, atau rincian_subtotal untuk jumlah kolom di tabel rincian.'),
            Toggle::make('uang')->label('Tampil sebagai rupiah')->inline(false)->live()->visible($is('rumus')),
            Toggle::make('wajib')->label('Wajib diisi')->inline(false)->live()->hidden($is('rumus', 'ya_tidak')),
            $dalam ? null : Toggle::make('tabel')->label('Tampil di daftar')->inline(false)->default(true)->hidden($is('tabel', 'foto', 'berkas')),
            $dalam ? null : Toggle::make('saring')->label('Bisa disaring')->inline(false)->visible($is('pilihan', 'data', 'ya_tidak', 'tanggal', 'waktu')),
            $dalam ? null : Toggle::make('publik')->label('Tampil di formulir umum')->inline(false)->hidden($is('rumus', 'data', 'foto', 'berkas', 'tabel'))->visible(fn (Get $get) => (bool) $get('../../public_form')),
            $dalam ? null : Toggle::make('lebar')->label('Selebar formulir')->inline(false)->live()->hidden($is('tabel')),
            $dalam ? null : TextInput::make('bagian')->label('Bagian')->maxLength(60)->placeholder('Tanpa bagian')->live(onBlur: true),
            $dalam ? null : TextInput::make('bawaan')->label('Isi awal')->maxLength(200)->live(onBlur: true)->hidden($is('rumus', 'tabel', 'foto', 'berkas', 'banyak', 'data'))->helperText($is('tanggal') ? null : null),
            $dalam ? null : TextInput::make('bantuan')->label('Keterangan di bawah isian')->maxLength(200)->live(onBlur: true),
            TextInput::make('key')->label('Kode untuk rumus')->maxLength(40)->placeholder(fn (Get $get) => StudioService::key((string) $get('label')) ?: null)->live(onBlur: true)->helperText($dalam ? null : 'Dibuat dari nama kolom bila kosong.'),
            $dalam ? null : Repeater::make('kolom')->label('Kolom tabel')->schema($this->kolom(true))->columns(3)->columnSpanFull()->collapsible()->itemLabel(fn (array $state) => $state['label'] ?? null)->addActionLabel('Tambah kolom tabel')->visible($is('tabel')),
        ]));
    }

    public function form(Schema $schema): Schema
    {
        $roles = fn () => Role::orderBy('name')->pluck('name', 'id');

        return $schema->statePath('data')->components([Tabs::make()->contained(false)->tabs([
            Tab::make('Kolom')->schema([
                Section::make()->columns(['default' => 1, 'md' => 2])->schema([
                    TextInput::make('name')->label('Nama aplikasi')->required()->maxLength(60)->live(onBlur: true), Select::make('icon')->label('Ikon')->options(StudioService::icons())->selectablePlaceholder(false),
                    TextInput::make('description')->label('Keterangan singkat')->maxLength(200), TextInput::make('prefix')->label('Awalan nomor')->maxLength(8)->placeholder('DATA'),
                ]),
                Repeater::make('fields')->label('Kolom')->schema($this->kolom())->columns(['default' => 1, 'md' => 2, 'xl' => 3])->collapsible()->collapsed()->cloneable()->reorderableWithButtons()->minItems(1)
                    ->itemLabel(fn (array $state) => filled($state['label'] ?? null) ? $state['label'].' · '.(StudioService::TYPES[$state['jenis'] ?? 'teks'] ?? '') : 'Kolom baru')->addActionLabel('Tambah kolom')
                    ->cloneAction(fn (Action $action) => $action->after(fn () => null)),
            ]),
            Tab::make('Tahap')->schema([
                Repeater::make('statuses')->label('Tahap kerja')->helperText('Data baru masuk ke tahap pertama. Kosongkan bila tidak perlu tahap.')->columns(2)->defaultItems(0)->reorderableWithButtons()->addActionLabel('Tambah tahap')->schema([
                    TextInput::make('nama')->label('Nama tahap')->required()->maxLength(40), Select::make('warna')->label('Warna')->options(StudioService::COLORS)->default('gray')->selectablePlaceholder(false),
                    Select::make('peran')->label('Yang boleh memindahkan ke sini')->multiple()->options($roles)->placeholder('Semua yang boleh mengubah'), Toggle::make('kunci')->label('Kunci data di tahap ini')->inline(false),
                ]),
            ]),
            Tab::make('Akses')->schema([Section::make()->columns(['default' => 1, 'md' => 2])->schema([
                Select::make('access.lihat')->label('Peran yang boleh melihat')->multiple()->options($roles), Select::make('access.ubah')->label('Peran yang boleh mengisi dan mengubah')->multiple()->options($roles),
                Toggle::make('public_form')->label('Buka formulir umum')->inline(false)->live()->helperText('Siapa pun yang punya tautannya bisa mengisi. Lalu tandai kolom yang tampil di formulir umum.'),
                Textarea::make('public_note')->label('Kalimat pembuka formulir')->rows(2)->maxLength(1000)->visible(fn (Get $get) => (bool) $get('public_form')),
                Toggle::make('is_active')->label('Aktif')->inline(false),
            ])->description('Bila kedua peran dikosongkan, aplikasi ini mengikuti hak Studio di Pengaturan > Peran.')]),
        ])]);
    }

    /** Formulir contoh yang ikut berubah selama kolomnya dirancang. */
    public function pratinjau(Schema $schema): Schema
    {
        return $schema->statePath('coba')->components(function () {
            try {
                return StudioForm::sections(StudioService::design(['statuses' => [], 'public_form' => false, 'name' => ($this->data['name'] ?? '') ?: 'Contoh'] + ($this->data ?? []))['fields']);
            } catch (BizException $e) {
                return [TextEntry::make('salah')->hiddenLabel()->state($e->getMessage())->color('warning')];
            }
        });
    }

    public function simpan(): void
    {
        $data = $this->form->getState();
        Act::try(function () use ($data) {
            $m = StudioService::saveModule($data, $this->app());
            $this->buka($m->refresh());
            Notification::make()->title('Rancangan disimpan.')->success()->send();
        });
    }

    protected function getHeaderActions(): array
    {
        $m = $this->app();

        return [
            Action::make('pakai')->label('Buka aplikasi')->icon('heroicon-m-arrow-top-right-on-square')->color('gray')->url(fn () => Aplikasi::getUrl(['m' => $m?->slug]))->visible((bool) $m),
            Action::make('ekspor')->label('Unduh rancangan')->icon('heroicon-m-arrow-down-tray')->color('gray')->action(fn () => response()->streamDownload(fn () => print (StudioService::export($m)), $m->slug.'.json'))->visible((bool) $m),
            Act::make('hapus', 'Hapus aplikasi', 'heroicon-m-trash', function () {
                StudioService::removeModule($this->app());
                $this->daftar();
            }, 'Aplikasi dihapus.', 'danger', [], true)->visible($m && Perm::can('studio', 'hapus')),
            Act::make('impor', 'Impor rancangan', 'heroicon-m-arrow-up-tray', function (array $data) {
                $this->buka(StudioService::import((string) Storage::disk('local')->get($data['berkas'])));
                Storage::disk('local')->delete($data['berkas']);
            }, 'Rancangan masuk. Periksa dulu sebelum dipakai.', 'gray', [FileUpload::make('berkas')->label('Berkas rancangan (.json)')->disk('local')->directory('impor')->acceptedFileTypes(['application/json', 'text/plain'])->maxSize(1024)->required()])->visible(! $m && ! $this->baru),
        ];
    }

    protected function getViewData(): array
    {
        return ['terbuka' => $this->a || $this->baru, 'daftar' => StudioModule::withCount('records')->orderBy('position')->get(), 'contoh' => StudioService::templates()];
    }
}
