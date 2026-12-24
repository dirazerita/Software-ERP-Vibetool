<?php

namespace App\Filament\Resources\Akuntansi;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Document;
use App\Models\Journal;
use App\Models\Recurring;
use App\Support\Rp;
use Filament\Schemas\Components\Utilities\Get;

class RecurringResource extends ErpResource
{
    protected static ?string $model = Recurring::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrow-path';

    public static ?string $module = 'akuntansi';

    public static ?string $cluster_ = 'Pencatatan';

    public static int $order = 24;

    public static array $names = ['Transaksi berulang', 'Transaksi berulang'];

    public static function fields(): array
    {
        return [
            F::text('name', 'Nama')->req()->search(),
            F::select('kind', 'Jenis', ['jurnal' => 'Jurnal', 'dokumen' => 'Dokumen jual/beli'])->req()->default('jurnal')->tune(fn ($c) => $c->live()),
            F::select('source_id', 'Contoh yang disalin', [])->form()->req()->opts(fn (Get $get) => $get('kind') === 'dokumen'
                ? Document::whereIn('type', ['faktur_jual', 'faktur_beli', 'pesanan_beli', 'pesanan_jual'])->latest('id')->limit(200)->get()->mapWithKeys(fn ($d) => [$d->id => $d->number.' · '.$d->partner?->name.' · '.Rp::f($d->total)])->all()
                : Journal::whereIn('type', ['umum', 'kas'])->latest('id')->limit(200)->get()->mapWithKeys(fn ($j) => [$j->id => $j->number.' · '.$j->description])->all()),
            F::num('interval_months', 'Setiap (bulan)')->req()->default(1),
            F::date('next_date', 'Berikutnya')->req()->default(fn () => now()->addMonth()),
            F::date('end_date', 'Berakhir'),
            F::bool('auto_post', 'Langsung posting')->default(true)->form(),
            F::num('run_count', 'Sudah dibuat')->list(),
            F::bool('is_active', 'Aktif')->default(true),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageRecurring::route('/'),
        ];
    }
}
