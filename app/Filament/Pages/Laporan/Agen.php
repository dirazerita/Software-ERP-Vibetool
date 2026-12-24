<?php

namespace App\Filament\Pages\Laporan;

use App\Erp\Act;
use App\Erp\ErpPage;
use App\Erp\Pick;
use App\Exceptions\BizException;
use App\Models\AgentTask;
use App\Models\Document;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Tax;
use App\Services\AgentService;
use App\Services\AiClient;
use App\Services\DocumentService;
use App\Services\InboxService;
use App\Support\Perm;
use App\Support\Rp;
use App\Support\Tenant;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Url;

class Agen extends ErpPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cpu-chip';

    protected static ?string $slug = 'agen-ai';

    public static ?string $module = 'laporan';

    public static ?string $cluster_ = 'Analitik';

    public static int $order = 21;

    public static string $label = 'Agen AI';

    protected string $view = 'erp.agen';

    #[Url(as: 'tugas')]
    public ?int $buka = null;

    public static function canAccess(): bool
    {
        return Perm::can('laporan') || Perm::can('pembelian', 'buat') || Perm::can('penjualan', 'buat');
    }

    public function pilih(?int $id): void
    {
        $this->buka = $id;
    }

    protected function tugas(): ?AgentTask
    {
        $t = $this->buka ? AgentTask::with('conversation', 'user:id,name')->find($this->buka) : null;

        return $t && AgentService::canSee($t) ? $t : null;
    }

    protected function must(): AgentTask
    {
        return $this->tugas() ?? throw new BizException('Tugas ini tidak ditemukan.');
    }

    protected function usul(array $arguments): array
    {
        return $this->tugas()?->proposal['usulan'][$arguments['ke'] ?? -1] ?? [];
    }

    public function ulangi(): void
    {
        Act::try(fn () => AgentService::retry($this->must()));
    }

    /** @return array<int, array{path: string, nama: string, mime: string}> */
    protected function files(array $data): array
    {
        return collect($data['berkas'] ?? [])->map(function ($path) use ($data) {
            $mime = (string) Storage::disk('local')->mimeType($path);
            isset(InboxService::FILES[$mime]) || throw new BizException('Pakai foto JPG, PNG, WebP, atau PDF.');

            return ['path' => $path, 'nama' => mb_substr((string) (((array) ($data['nama_berkas'] ?? []))[$path] ?? basename($path)), 0, 150), 'mime' => $mime];
        })->values()->all();
    }

    protected function mulai(string $kind, array $data): void
    {
        $this->buka = AgentService::start($kind, $data['isi'] ?? null, $this->files($data))->id;
    }

    protected function getHeaderActions(): array
    {
        $berkas = fn (bool $wajib) => FileUpload::make('berkas')->label('Foto atau PDF')->disk('local')->directory(fn () => 'agen/'.Tenant::id())->multiple()->maxFiles(5)->maxSize(10240)->acceptedFileTypes(array_keys(InboxService::FILES))->storeFileNamesIn('nama_berkas')->required($wajib);
        $kirim = 'Isinya dikirim ke layanan AI dengan kunci API perusahaan Anda. Hasilnya selalu menunggu persetujuan.';

        return array_map(fn ($a) => $a->modalDescription($kirim), [
            Act::make('faktur', 'Baca faktur', 'heroicon-m-document-magnifying-glass', fn (array $data) => $this->mulai('faktur', $data), 'Faktur sedang dibaca.', 'primary', [$berkas(true)])->visible(fn () => AiClient::ready() && Perm::can('pembelian', 'buat')),
            Act::make('pesanan', 'Susun pesanan', 'heroicon-m-shopping-cart', fn (array $data) => $this->mulai('pesanan', $data), 'Pesanan sedang disusun.', 'gray', [Textarea::make('isi')->label('Tempel isi email atau pesan')->rows(8)->maxLength(30000)->requiredWithout('berkas'), $berkas(false)])->visible(fn () => AiClient::ready() && Perm::can('penjualan', 'buat')),
            Act::make('bebas', 'Beri tugas', 'heroicon-m-sparkles', fn (array $data) => $this->mulai('bebas', $data), 'Agen mulai bekerja.', 'gray', [
                Select::make('contoh')->label('Contoh tugas')->options(['tagih' => 'Ingatkan tagihan terlambat', 'stok' => 'Pesan barang yang hampir habis', 'ikuti' => 'Tindak lanjuti penawaran'])->live()->dehydrated(false)->afterStateUpdated(fn ($state, Set $set) => $state && $set('isi', AgentService::PRESETS[$state])),
                Textarea::make('isi')->label('Tugas')->rows(6)->required()->maxLength(8000),
            ])->visible(fn () => AiClient::ready()),
        ]);
    }

    public function setujuDokumenAction(): Action
    {
        $partner = fn (string $side) => Select::make('partner_id')->label($side === 'jual' ? 'Pelanggan' : 'Pemasok')->searchable()->live()->options(fn (Get $get) => Partner::where($side === 'jual' ? 'is_customer' : 'is_vendor', true)->orderBy('name')->limit(50)->pluck('name', 'id'))
            ->getSearchResultsUsing(fn (string $search) => Partner::where($side === 'jual' ? 'is_customer' : 'is_vendor', true)->whereLike('name', "%$search%")->limit(50)->pluck('name', 'id'))->getOptionLabelUsing(fn ($value) => Partner::find($value)?->name);

        return Act::make('setujuDokumen', 'Periksa dan buat', 'heroicon-m-check', function (array $data, array $arguments) {
            $doc = AgentService::approve($this->must(), (int) $arguments['ke'], $data);

            return DocumentService::label($doc->type).' '.$doc->number.' dibuat sebagai draf.';
        }, null, 'primary')->modalWidth('5xl')->modalSubmitActionLabel('Buat draf')
            ->fillForm(fn (array $arguments) => $this->usul($arguments))
            ->schema(function (array $arguments) use ($partner) {
                $u = $this->usul($arguments);
                $type = $u['tipe'] ?? 'pesanan_jual';
                $side = config('erp.documents')[$type]['side'];
                $bill = $type === 'faktur_beli';

                return [Grid::make(3)->schema(array_values(array_filter([
                    $type === 'permintaan_beli' ? null : $partner($side)->required(),
                    TextInput::make('reference')->label($bill ? 'Nomor faktur pemasok' : 'Nomor pesanan pelanggan')->maxLength(100)->visible($type !== 'permintaan_beli'),
                    DatePicker::make('date')->label('Tanggal')->required(),
                    $bill ? DatePicker::make('due_date')->label('Jatuh tempo') : null,
                    $bill ? Select::make('source_id')->label('Untuk pesanan pembelian')->placeholder('Tanpa pesanan')->live()->helperText('Bila dipilih, barang dan harganya diambil dari pesanan itu.')
                        ->options(fn (Get $get) => $get('partner_id') ? Document::whereIn('type', ['pesanan_beli', 'penerimaan'])->where('partner_id', $get('partner_id'))->whereIn('status', ['terbuka', 'selesai'])->latest('id')->limit(30)->get()->mapWithKeys(fn ($d) => [$d->id => $d->number.' · '.Rp::f($d->total)]) : []) : null,
                    Toggle::make('tax_inclusive')->label('Harga termasuk pajak')->inline(false),
                    TextInput::make('discount_amount')->label('Potongan')->numeric()->minValue(0), TextInput::make('shipping')->label('Ongkos kirim')->numeric()->minValue(0),
                ]))),
                    Repeater::make('lines')->label('Barang')->hidden(fn (Get $get) => (bool) $get('source_id'))->columns(12)->reorderable(false)->minItems(1)->schema([
                        Select::make('product_id')->label('Produk')->columnSpan(4)->searchable()->getSearchResultsUsing(fn (string $search) => Product::where('is_active', true)->where(fn ($q) => $q->whereLike('name', "%$search%")->orWhereLike('sku', "%$search%"))->limit(30)->pluck('name', 'id'))->getOptionLabelUsing(fn ($value) => Product::find($value)?->name),
                        TextInput::make('description')->label('Keterangan')->columnSpan(3)->maxLength(500),
                        TextInput::make('qty')->label('Jumlah')->numeric()->required()->minValue(0),
                        TextInput::make('price')->label('Harga')->numeric()->required()->minValue(0)->columnSpan(2),
                        TextInput::make('discount')->label('Diskon %')->numeric()->minValue(0)->maxValue(100),
                        Select::make('tax_id')->label('Pajak')->placeholder('Tanpa')->options(fn () => Tax::where('is_active', true)->pluck('code', 'id')),
                    ]),
                    Textarea::make('notes')->label('Catatan')->rows(2)->maxLength(2000)];
            });
    }

    public function setujuPesanAction(): Action
    {
        return Act::make('setujuPesan', 'Periksa dan kirim', 'heroicon-m-paper-airplane', function (array $data, array $arguments) {
            $m = AgentService::approve($this->must(), (int) $arguments['ke'], $data);

            return 'Pesan ke '.$m->recipient.' masuk antrean kirim.';
        }, null, 'primary')->modalWidth('2xl')->modalSubmitActionLabel('Kirim')->modalDescription(fn (array $arguments) => 'Kepada '.($this->usul($arguments)['mitra'] ?? '').', '.($this->usul($arguments)['tujuan'] ?? ''))
            ->fillForm(fn (array $arguments) => $this->usul($arguments))
            ->schema(fn (array $arguments) => [TextInput::make('judul')->label('Judul')->maxLength(200)->visible(($this->usul($arguments)['kanal'] ?? '') === 'email'), Textarea::make('isi')->label('Isi pesan')->rows(10)->required()->maxLength(4000)]);
    }

    public function setujuTugasAction(): Action
    {
        return Act::make('setujuTugas', 'Buat tugas', 'heroicon-m-check', fn (array $data, array $arguments) => AgentService::approve($this->must(), (int) $arguments['ke'], $data) ? 'Tugas dibuat.' : null, null, 'primary')
            ->fillForm(fn (array $arguments) => $this->usul($arguments) + ['user_id' => auth()->id()])
            ->schema([TextInput::make('judul')->label('Judul')->required()->maxLength(200), DatePicker::make('tanggal')->label('Tanggal')->required(), Select::make('user_id')->label('Dikerjakan oleh')->options(fn () => Pick::users())->required(), Textarea::make('catatan')->label('Catatan')->rows(3)->maxLength(1000)]);
    }

    public function tolakAction(): Action
    {
        return Act::make('tolak', 'Tolak', 'heroicon-m-x-mark', fn (array $arguments) => AgentService::reject($this->must(), (int) $arguments['ke']), 'Usulan ditolak.');
    }

    protected function getViewData(): array
    {
        $see = array_keys(array_filter(['faktur' => Perm::can('pembelian', 'buat'), 'pesanan' => Perm::can('penjualan', 'buat')]));

        return ['siap' => AiClient::ready(), 'aktif' => $this->tugas(), 'daftar' => AgentTask::where(fn ($q) => $q->where('user_id', auth()->id())->orWhereIn('kind', $see))->latest('id')->limit(60)->get()];
    }
}
