<?php

namespace App\Filament\Resources\Sdm;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Announcement;

class AnnouncementResource extends ErpResource
{
    protected static ?string $model = Announcement::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-speaker-wave';

    public static ?string $module = 'sdm';

    public static ?string $cluster_ = 'Pengembangan';

    public static int $order = 60;

    public static array $names = ['Pengumuman', 'Pengumuman'];

    public static function fields(): array
    {
        return [
            F::text('title', 'Judul')->req()->search(),
            F::area('body', 'Isi')->req(),
            F::datetime('published_at', 'Tampil mulai')->default(fn () => now()),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageAnnouncement::route('/'),
        ];
    }
}
