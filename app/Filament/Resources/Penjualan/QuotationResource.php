<?php

namespace App\Filament\Resources\Penjualan;

use App\Erp\DocumentResource;

class QuotationResource extends DocumentResource
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $slug = 'penawaran';

    public static ?string $module = 'penjualan';

    public static ?string $cluster_ = 'Transaksi';

    public static int $order = 20;

    public static array $names = ['Penawaran', 'Penawaran'];

    public static string $type = 'penawaran';

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListQuotation::route('/'),
            'create' => Pages\CreateQuotation::route('/baru'),
            'view' => Pages\ViewQuotation::route('/{record}'),
            'edit' => Pages\EditQuotation::route('/{record}/ubah'),
        ];
    }
}
