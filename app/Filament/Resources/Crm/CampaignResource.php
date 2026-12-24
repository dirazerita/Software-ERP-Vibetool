<?php

namespace App\Filament\Resources\Crm;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Campaign;
use App\Services\MarketingService;
use App\Support\Perm;
use Illuminate\Database\Eloquent\Model;

class CampaignResource extends ErpResource
{
    protected static ?string $model = Campaign::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-megaphone';

    public static ?string $module = 'crm';

    public static ?string $cluster_ = 'Pemasaran';

    public static int $order = 40;

    public static array $names = ['Kampanye', 'Kampanye'];

    public static function fields(): array
    {
        return [
            F::text('name', 'Nama')->req()->search(),
            F::select('channel', 'Saluran', ['email' => 'Email', 'whatsapp' => 'WhatsApp'])->req()->default('email'),
            F::select('segment', 'Penerima', ['semua' => 'Semua pelanggan', 'grup' => 'Kelompok pelanggan', 'tidur' => 'Tidak belanja 90 hari', 'prospek' => 'Prospek terbuka'])->req()->default('semua')->help('Kirim hanya ke orang yang setuju menerima pesan promosi.'),
            F::text('segment_group', 'Nama kelompok')->form(),
            F::text('subject', 'Subjek email')->form(),
            F::area('message', 'Pesan')->req()->help('Pakai {nama} untuk menyebut nama penerima.'),
            F::num('recipients', 'Penerima')->list(),
            F::status(['draft' => 'Draf', 'terkirim' => 'Terkirim']),
            F::datetime('sent_at', 'Dikirim')->list(),
        ];
    }

    public static function locked(Model $record): bool
    {
        return $record->status !== 'draft';
    }

    public static function rowActions(): array
    {
        return [
            Act::make('kirim', 'Kirim', 'heroicon-m-paper-airplane', fn (Campaign $record) => 'Masuk antrean kirim: '.MarketingService::send($record).' penerima.', null, 'success', [], 'Pesan akan dikirim ke semua penerima dalam segmen ini. Pastikan mereka sudah setuju menerima promosi.')
                ->visible(fn (Campaign $record) => $record->status === 'draft' && Perm::can('crm', 'proses')),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageCampaign::route('/'),
        ];
    }
}
