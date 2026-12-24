<?php

namespace App\Erp;

use App\Models\Branch;
use App\Models\Document;
use App\Models\DocumentLine;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Tax;
use App\Models\Unit;
use App\Services\CoretaxService;
use App\Services\DocumentService;
use App\Services\PriceService;
use App\Services\StockService;
use App\Support\Rp;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Satu layar untuk semua dokumen jual dan beli; turunannya hanya menyebut jenisnya. */
abstract class DocumentResource extends ErpResource
{
    protected static ?string $model = Document::class;

    public static string $type = 'faktur_jual';

    public static function sell(): bool
    {
        return DocumentService::config(static::$type)['side'] === 'jual';
    }

    /** Dokumen yang memakai harga. Surat jalan dan permintaan beli tidak. */
    public static function priced(): bool
    {
        return ! in_array(static::$type, ['pengiriman', 'permintaan_beli', 'rfq'], true);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('type', static::$type);
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['number', 'reference'];
    }

    public static function creating(array $data): array
    {
        return ['type' => static::$type, 'status' => 'draft', 'user_id' => auth()->id()] + $data;
    }

    public static function saved(Model $record): void
    {
        DocumentService::recalc($record);
    }

    public static function locked(Model $record): bool
    {
        return ! in_array($record->status, ['draft', 'ditolak'], true);
    }

    public static function fields(): array
    {
        $invoice = in_array(static::$type, ['faktur_jual', 'faktur_beli'], true);

        return array_values(array_filter([
            F::text('number', 'Nomor')->list()->search(),
            F::date('date', 'Tanggal')->filter(),
            F::rel('partner_id', static::sell() ? 'Pelanggan' : 'Pemasok', 'partner')->filter()->search(),
            $invoice || static::$type === 'pesanan_beli' ? F::date('due_date', $invoice ? 'Jatuh tempo' : 'Diminta tanggal')->filter()->column(fn ($c) => $c->color(fn (Document $record) => $record->status === 'terbuka' && $record->due_date && $record->due_date < now()->startOfDay() ? 'danger' : null)) : null,
            F::text('reference', 'Referensi')->search()->more(),
            static::priced() ? F::money('total', 'Total')->list()->total() : null,
            $invoice ? F::money('sisa', 'Sisa')->list()->column(fn ($c) => $c->state(fn (Document $record) => $record->status === 'terbuka' ? $record->total - $record->paid : 0)->sortable(false)) : null,
            F::rel('salesperson_id', 'Sales', 'salesperson')->filter()->more(),
            F::rel('project_id', 'Proyek', 'project')->filter()->more(),
            F::rel('branch_id', 'Cabang', 'branch')->filter()->more(),
            F::status(config('erp.statuses')),
        ]));
    }

    public static function form(Schema $schema): Schema
    {
        $sell = static::sell();
        $priced = static::priced();
        $goods = ! in_array(static::$type, ['penawaran', 'rfq', 'permintaan_beli'], true);

        $head = [
            Select::make('partner_id')->label($sell ? 'Pelanggan' : 'Pemasok')->searchable()->preload()->live()
                ->relationship('partner', 'name', fn (Builder $query) => $query->where($sell ? 'is_customer' : 'is_vendor', true)->where('is_blocked', false))
                ->required(! in_array(static::$type, ['permintaan_beli', 'rfq'], true))->visible(static::$type !== 'rfq')
                ->afterStateUpdated(function ($state, Set $set, Get $get) use ($sell) {
                    if (! $p = $state ? Partner::find($state) : null) {
                        return;
                    }
                    $set('currency', $p->currency);
                    $set('rate', PriceService::rate($p->currency, $get('date')));
                    $sell && $p->salesperson_id && $set('salesperson_id', $p->salesperson_id);
                    in_array(static::$type, ['faktur_jual', 'faktur_beli'], true) && $set('due_date', Carbon::parse($get('date') ?: now())->addDays((int) $p->term_days)->format('Y-m-d'));
                })
                ->createOptionForm([TextInput::make('name')->label('Nama')->required(), TextInput::make('phone')->label('Telepon'), TextInput::make('email')->label('Email')->email(), Textarea::make('address')->label('Alamat')])
                ->createOptionUsing(fn (array $data) => Partner::create($data + ['is_customer' => $sell, 'is_vendor' => ! $sell, 'whatsapp' => $data['phone'] ?? null])->id),
            DatePicker::make('date')->label('Tanggal')->required()->default(now()),
            DatePicker::make('due_date')->label(match (static::$type) {
                'penawaran' => 'Berlaku sampai', 'faktur_jual', 'faktur_beli' => 'Jatuh tempo', default => 'Dibutuhkan tanggal',
            })->visible(! in_array(static::$type, ['pengiriman', 'penerimaan', 'retur_jual', 'retur_beli'], true)),
            Select::make('warehouse_id')->label('Gudang')->relationship('warehouse', 'name')->default(fn () => StockService::defaultWarehouse())->live()->required($goods),
            TextInput::make('reference')->label($sell ? 'No. PO pelanggan / referensi' : 'No. dokumen pemasok')->maxLength(100),
            Select::make('salesperson_id')->label('Sales')->relationship('salesperson', 'name', fn (Builder $query) => $query->where('is_sales', true))->visible($sell),
            Select::make('employee_id')->label('Diminta oleh')->relationship('employee', 'name')->searchable()->preload()->visible(static::$type === 'permintaan_beli'),
        ];
        $more = [
            Select::make('currency')->label('Mata uang')->options(fn () => PriceService::currencyOptions())->default('IDR')->live()->visible($priced)
                ->afterStateUpdated(fn ($state, Set $set, Get $get) => $set('rate', PriceService::rate($state ?? 'IDR', $get('date')))),
            TextInput::make('rate')->label('Kurs')->numeric()->default(1)->visible(fn (Get $get) => $priced && ($get('currency') ?? 'IDR') !== 'IDR'),
            Select::make('branch_id')->label('Cabang')->relationship('branch', 'name')->default(fn () => Branch::orderBy('id')->value('id')),
            Select::make('project_id')->label('Proyek')->relationship('project', 'name')->searchable()->preload(),
            Select::make('cost_center_id')->label('Pusat biaya')->relationship('costCenter', 'name')->visible(! $sell),
            TextInput::make('tax_number')->label('Nomor faktur pajak')->visible(in_array(static::$type, ['faktur_jual', 'faktur_beli', 'retur_jual', 'retur_beli'], true)),
            Toggle::make('tax_inclusive')->label('Harga sudah termasuk pajak')->inline(false)->live()->visible($priced),
            Toggle::make('update_stock')->label($sell ? 'Barang langsung keluar gudang' : 'Barang langsung masuk gudang')->inline(false)->visible(in_array(static::$type, ['faktur_jual', 'faktur_beli'], true))
                ->disabled(fn (?Document $record) => $record?->source !== null && in_array($record->source->type, ['pengiriman', 'penerimaan'], true))->helperText('Nyalakan bila tidak memakai surat jalan/penerimaan terpisah.'),
            Textarea::make('ship_address')->label('Alamat kirim')->rows(2)->visible($sell)->columnSpanFull(),
        ];
        $custom = static::customFields();

        return $schema->columns(1)->components(array_values(array_filter([
            Section::make()->compact()->columns(['default' => 1, 'md' => 2, 'xl' => 3])->schema($head),
            Section::make('Barang dan jasa')->compact()->schema([static::linesRepeater($sell, $priced)]),
            Grid::make(['default' => 1, 'lg' => 5])->schema([
                Section::make()->compact()->columnSpan(['lg' => 3])->schema([
                    Textarea::make('notes')->label('Catatan')->rows(2),
                    Textarea::make('terms')->label('Syarat dan ketentuan')->rows(2)->visible(in_array(static::$type, ['penawaran', 'pesanan_jual', 'pesanan_beli', 'faktur_jual'], true)),
                ]),
                Section::make()->compact()->columnSpan(['lg' => 2])->columns(2)->visible($priced)->schema([
                    TextInput::make('discount_amount')->label('Potongan')->numeric()->default(0)->live(onBlur: true),
                    TextInput::make('shipping')->label('Ongkos kirim')->numeric()->default(0)->live(onBlur: true),
                    TextInput::make('dp_applied')->label('Uang muka dipakai')->numeric()->default(0)->live(onBlur: true)->visible(fn (?Document $record) => (float) $record?->dp_applied > 0),
                    TextInput::make('promo_code')->label('Kode promo')->visible($sell),
                    View::make('erp.total-dokumen')->columnSpanFull()->viewData(['hitung' => null]),
                ]),
            ]),
            Section::make('Rincian lain')->compact()->collapsed()->columns(['default' => 1, 'md' => 2, 'xl' => 3])->schema($more),
            $custom ? Section::make('Kolom tambahan')->compact()->columns(3)->schema($custom) : null,
        ])));
    }

    protected static function linesRepeater(bool $sell, bool $priced): Repeater
    {
        $moves = in_array(static::$type, ['pengiriman', 'penerimaan', 'faktur_jual', 'faktur_beli', 'retur_jual', 'retur_beli'], true);
        $columns = array_values(array_filter([
            TableColumn::make('Produk')->width('260px'),
            TableColumn::make('Keterangan')->markAsRequired(),
            TableColumn::make('Jumlah')->markAsRequired()->width('100px'),
            TableColumn::make('Satuan')->width('110px'),
            $priced ? TableColumn::make('Harga')->width('150px') : null,
            $priced ? TableColumn::make('Disk %')->width('85px') : null,
            $priced ? TableColumn::make('Pajak')->width('120px') : null,
            ! $sell ? TableColumn::make('Akun biaya')->width('170px') : null,
            $moves ? TableColumn::make('Lot/seri')->width('130px') : null,
            static::$type === 'penerimaan' || static::$type === 'faktur_beli' ? TableColumn::make('Kedaluwarsa')->width('145px') : null,
        ]));
        $schema = array_values(array_filter([
            Select::make('product_id')->label('Produk')->options(fn () => static::productOptions())->searchable()
                ->getSearchResultsUsing(fn (string $search) => static::productOptions($search))->getOptionLabelUsing(fn ($value) => ($p = Product::find($value)) ? $p->sku.' · '.$p->name : null)
                ->live()->afterStateUpdated(fn ($state, Set $set, Get $get) => static::fillFromProduct($state, $set, $get)),
            TextInput::make('description')->label('Keterangan')->required()->maxLength(500),
            TextInput::make('qty')->label('Jumlah')->numeric()->required()->default(1)->minValue(0.0001)->live(onBlur: true)
                ->afterStateUpdated(function ($state, Set $set, Get $get) use ($sell, $priced) {
                    // Harga bertingkat mengikuti jumlah.
                    if ($sell && $priced && $get('product_id') && ($product = Product::find($get('product_id')))) {
                        $partner = $get('../../partner_id') ? Partner::find($get('../../partner_id')) : null;
                        if ($partner?->price_list_id) {
                            $factor = (float) ($get('factor') ?: 1);
                            $price = PriceService::price($product, $partner, (float) $state * $factor, $get('../../date'));
                            $set('price', round($price['price'] * $factor, 2));
                            $set('discount', $price['discount']);
                        }
                    }
                }),
            Select::make('unit_id')->label('Satuan')->placeholder('-')->options(fn (Get $get) => static::unitOptions($get('product_id')))->live()
                ->afterStateUpdated(function ($state, Set $set, Get $get) {
                    if ($product = Product::find($get('product_id'))) {
                        $old = (float) ($get('factor') ?: 1);
                        $new = DocumentService::factor($product, (int) $state);
                        $set('factor', $new);
                        $set('price', round((float) $get('price') / $old * $new, 2));
                    }
                }),
            $priced ? TextInput::make('price')->label('Harga')->numeric()->default(0)->live(onBlur: true) : null,
            $priced ? TextInput::make('discount')->label('Diskon %')->numeric()->default(0)->minValue(0)->maxValue(100)->live(onBlur: true) : null,
            $priced ? Select::make('tax_id')->label('Pajak')->placeholder('-')->options(fn () => Tax::where('is_active', true)->pluck('code', 'id'))->live() : null,
            ! $sell ? Pick::accounts('account_id', 'Akun', ['beban', 'aset']) : null,
            $moves ? TextInput::make('lot_number')->label('Lot/seri')->maxLength(100) : null,
            static::$type === 'penerimaan' || static::$type === 'faktur_beli' ? DatePicker::make('expired_at')->label('Kedaluwarsa') : null,
            Hidden::make('factor')->default(1),
            Hidden::make('source_line_id'),
        ]));

        return Repeater::make('lines')->hiddenLabel()->relationship()->table($columns)->schema($schema)->compact()->defaultItems(1)->minItems(1)->reorderable(false)->addActionLabel('Tambah barang')->live()
            // Baris hasil lanjutan dokumen lain harus tetap menunjuk baris asal yang sah.
            ->mutateRelationshipDataBeforeCreateUsing(fn (array $data) => ['source_line_id' => null] + $data)
            ->mutateRelationshipDataBeforeSaveUsing(fn (array $data, DocumentLine $record) => ['source_line_id' => $record->source_line_id] + $data);
    }

    protected static function productOptions(string $search = ''): array
    {
        return Product::where('is_active', true)->where(static::sell() ? 'is_sold' : 'is_purchased', true)
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->whereLike('name', "%$search%")->orWhereLike('sku', "%$search%")->orWhere('barcode', $search)))
            ->orderBy('name')->limit(50)->get()->mapWithKeys(fn ($p) => [$p->id => $p->sku.' · '.$p->name])->all();
    }

    protected static function unitOptions(?int $productId): array
    {
        $product = $productId ? Product::with('units')->find($productId) : null;
        if (! $product) {
            return Unit::orderBy('name')->pluck('name', 'id')->all();
        }

        return Unit::whereIn('id', $product->units->pluck('unit_id')->push($product->unit_id))->pluck('name', 'id')->all();
    }

    protected static function fillFromProduct(mixed $state, Set $set, Get $get): void
    {
        if (! $state) {
            return;
        }
        $doc = new Document(['type' => static::$type, 'date' => $get('../../date') ?: now(), 'partner_id' => $get('../../partner_id')]);
        $line = DocumentService::fillLine($doc, ['product_id' => $state, 'qty' => (float) ($get('qty') ?: 1)]);
        foreach (['description', 'unit_id', 'factor', 'price', 'tax_id'] as $key) {
            $set($key, $line[$key] ?? null);
        }
        $set('discount', $line['discount'] ?? 0);
    }

    /** Hitungan langsung di formulir, memakai rumus yang sama dengan saat disimpan. */
    public static function preview(array $state): array
    {
        $taxes = Tax::all()->keyBy('id');

        return DocumentService::totals(array_values(array_map(fn ($l) => [
            'qty' => (float) ($l['qty'] ?? 0), 'price' => (float) ($l['price'] ?? 0), 'discount' => (float) ($l['discount'] ?? 0), 'tax' => $taxes[$l['tax_id'] ?? 0] ?? null,
        ], $state['lines'] ?? [])), [
            'tax_inclusive' => $state['tax_inclusive'] ?? false, 'discount_amount' => (float) ($state['discount_amount'] ?? 0), 'dp_applied' => (float) ($state['dp_applied'] ?? 0), 'shipping' => (float) ($state['shipping'] ?? 0),
        ]);
    }

    public static function rowActions(): array
    {
        return [Action::make('cetak')->hiddenLabel()->tooltip('Cetak')->icon('heroicon-m-printer')->color('gray')->url(fn (Document $record) => route('cetak.dokumen', $record))->openUrlInNewTab()];
    }

    public static function bulk(): array
    {
        $bulk = [];
        if (static::$type === 'faktur_jual') {
            $bulk[] = Act::bulk('coretax', 'Ekspor XML Coretax', 'heroicon-m-document-arrow-down', function ($records) {
                $xml = CoretaxService::invoices($records->whereIn('status', ['terbuka', 'selesai'])->values());

                return response()->streamDownload(fn () => print ($xml), 'faktur-keluaran-'.now()->format('Ymd-His').'.xml', ['Content-Type' => 'application/xml']);
            });
        }

        if (static::$type === 'retur_beli') {
            $bulk[] = Act::bulk('coretax', 'Ekspor XML Coretax', 'heroicon-m-document-arrow-down', function ($records) {
                $xml = CoretaxService::returns($records->whereIn('status', ['terbuka', 'selesai'])->values());

                return response()->streamDownload(fn () => print ($xml), 'retur-masukan-'.now()->format('Ymd-His').'.xml', ['Content-Type' => 'application/xml']);
            });
        }

        return $bulk;
    }

    /** Resource Filament untuk satu jenis dokumen. */
    public static function for(string $type): string
    {
        static $map = [];
        if (! $map) {
            foreach (filament()->getPanel('app')->getResources() as $r) {
                is_subclass_of($r, self::class) && $map[$r::$type] = $r;
            }
        }

        return $map[$type];
    }

    public static function link(Document $doc): string
    {
        return static::for($doc->type)::getUrl('view', ['record' => $doc]);
    }

    public static function money(Document $doc, float $value): string
    {
        return Rp::f($value, $doc->currency);
    }
}
