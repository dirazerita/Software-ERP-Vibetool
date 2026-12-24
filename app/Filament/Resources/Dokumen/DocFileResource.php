<?php

namespace App\Filament\Resources\Dokumen;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\DocFile;
use Filament\Actions\Action;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DocFileResource extends ErpResource
{
    protected static ?string $model = DocFile::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document';

    public static ?string $module = 'dokumen';

    public static ?string $cluster_ = 'Berkas';

    public static int $order = 10;

    public static array $names = ['Berkas', 'Berkas'];

    public static function fields(): array
    {
        return [
            F::text('name', 'Nama')->req()->search(),
            F::text('folder', 'Folder')->search()->default('Umum'),
            F::file('path', 'Berkas')->req(),
            F::text('tags', 'Label')->search(),
            F::date('expires_at', 'Berlaku sampai')->filter()->column(fn ($c) => $c->color(fn (DocFile $record) => $record->expires_at && $record->expires_at < now()->addDays(30) ? 'danger' : null)),
            F::num('version', 'Versi')->list(),
            F::rel('user_id', 'Diunggah oleh', 'user')->list(),
            F::datetime('updated_at', 'Diperbarui')->list(),
            F::area('notes', 'Catatan'),
        ];
    }

    public static function creating(array $data): array
    {
        return $data + ['user_id' => auth()->id()];
    }

    public static function rowActions(): array
    {
        return [Action::make('unduh')->label('Unduh')->icon('heroicon-m-arrow-down-tray')->action(fn (DocFile $record) => Storage::disk('local')->download($record->path, Str::slug($record->name).'.'.pathinfo($record->path, PATHINFO_EXTENSION)))];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageDocFile::route('/'),
        ];
    }
}
