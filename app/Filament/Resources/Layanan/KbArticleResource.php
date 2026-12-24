<?php

namespace App\Filament\Resources\Layanan;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\KbArticle;

class KbArticleResource extends ErpResource
{
    protected static ?string $model = KbArticle::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-book-open';

    public static ?string $module = 'layanan';

    public static ?string $cluster_ = 'Bantuan';

    public static int $order = 11;

    public static array $names = ['Artikel', 'Basis pengetahuan'];

    public static function fields(): array
    {
        return [
            F::text('title', 'Judul')->req()->search(),
            F::text('category', 'Kategori')->search(),
            F::area('body', 'Isi')->req()->tune(fn ($c) => $c->rows(12)),
            F::bool('is_public', 'Bisa dibaca pelanggan')->default(true),
            F::num('views', 'Dibaca')->list(),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageKbArticle::route('/'),
        ];
    }
}
