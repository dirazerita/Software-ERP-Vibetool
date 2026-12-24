<?php

namespace App\Filament\Resources\Akuntansi;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\BankLink;
use App\Services\BankFeedService;
use App\Support\Perm;

class BankLinkResource extends ErpResource
{
    protected static ?string $model = BankLink::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-signal';

    public static ?string $module = 'akuntansi';

    public static ?string $cluster_ = 'Pencatatan';

    public static int $order = 24;

    public static array $names = ['Sambungan bank', 'Sambungan bank'];

    public static function fields(): array
    {
        return [
            F::rel('account_id', 'Rekening di sini', 'account', 'name', fn ($q) => $q->where('subtype', 'bank'))->req(),
            F::select('external_id', 'Rekening di Moota', [])->opts(fn () => rescue(fn () => BankFeedService::ready() ? BankFeedService::banks() : [], [], false))->req()->help(BankFeedService::ready() ? '' : 'Isi dulu token Moota di Pengaturan > Perusahaan > Integrasi.')->form(),
            F::text('label', 'Catatan'),
            F::datetime('synced_at', 'Terakhir ditarik')->list(),
        ];
    }

    public static function rowActions(): array
    {
        return [Act::make('tarik', 'Tarik mutasi', 'heroicon-m-arrow-down-tray', function (BankLink $record) {
            $r = BankFeedService::pull($record);

            return "{$r['baru']} mutasi baru, {$r['cocok']} langsung cocok.";
        }, null, 'primary')->visible(fn () => BankFeedService::ready() && Perm::can('akuntansi', 'proses'))];
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageBankLink::route('/')];
    }
}
