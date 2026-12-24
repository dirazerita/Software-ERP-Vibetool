<?php

namespace App\Filament\Pages\Pengaturan;

use App\Erp\Act;
use App\Erp\ErpPage;
use App\Models\ApiToken;
use App\Support\Perm;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;

class TokenApi extends ErpPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-command-line';

    protected static ?string $slug = 'token-api';

    public static ?string $module = 'pengaturan';

    public static ?string $cluster_ = 'Integrasi';

    public static int $order = 51;

    public static string $label = 'Token API';

    protected string $view = 'erp.token';

    public ?string $baru = null;

    protected function getHeaderActions(): array
    {
        return [Act::make('buat', 'Buat token', 'heroicon-m-plus', function (array $data) {
            $plain = 'erp_'.bin2hex(random_bytes(24));
            ApiToken::create(['user_id' => auth()->id(), 'name' => $data['nama'], 'token' => hash('sha256', $plain), 'abilities' => $data['tulis'] ? ['baca', 'tulis'] : ['baca'], 'expires_at' => $data['sampai'] ?? null]);
            $this->baru = $plain;
        }, 'Token dibuat.', 'primary', [TextInput::make('nama')->label('Nama')->required(), Toggle::make('tulis')->label('Boleh menulis data'), DatePicker::make('sampai')->label('Berlaku sampai')])->visible(fn () => Perm::can('pengaturan', 'buat'))];
    }

    public function cabut(int $id): void
    {
        abort_unless(Perm::can('pengaturan', 'hapus'), 403);
        ApiToken::findOrFail($id)->delete();
        Notification::make()->title('Token dicabut.')->success()->send();
    }

    protected function getViewData(): array
    {
        return ['tokens' => ApiToken::with('user')->latest('id')->get()];
    }
}
