<?php

namespace App\Filament\Resources\Crm;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\QuickReply;

class QuickReplyResource extends ErpResource
{
    protected static ?string $model = QuickReply::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-bolt';

    public static ?string $module = 'crm';

    public static ?string $cluster_ = 'Kotak masuk';

    public static int $order = 5;

    public static array $names = ['Balasan cepat', 'Balasan cepat'];

    public static function fields(): array
    {
        return [
            F::text('shortcut', 'Judul')->req()->search(),
            F::area('body', 'Isi balasan')->req()->list()->help('{nama} diganti nama pelanggan.'),
            F::bool('is_active', 'Aktif')->default(true),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageQuickReply::route('/'),
        ];
    }
}
