<?php

namespace App\Filament\Pages\Pengaturan;

use App\Erp\Act;
use App\Erp\ErpPage;
use App\Services\CompanySetup;
use App\Support\Perm;
use App\Support\Tenant;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;

class PengaturanPerusahaan extends ErpPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-office-2';

    protected static ?string $slug = 'pengaturan-perusahaan';

    public static ?string $module = 'pengaturan';

    public static ?string $cluster_ = 'Organisasi';

    public static int $order = 10;

    public static string $label = 'Perusahaan';

    protected static string $need = 'ubah';

    protected string $view = 'erp.formulir';

    public ?array $data = [];

    public function mount(): void
    {
        $c = Tenant::require();
        $settings = $c->settings ?? [];
        // Rahasia tidak pernah dikirim balik ke layar.
        foreach (\App\Erp\CompanyForm::SECRETS as $key) {
            data_get($settings, $key) && data_set($settings, $key, '');
        }
        $this->form->fill($c->only(['name', 'legal_name', 'npwp', 'nitku', 'phone', 'email', 'address', 'city', 'logo', 'parent_id']) + ['s' => $settings]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->columns(1)->components(\App\Erp\CompanyForm::schema());
    }

    public function simpan(): void
    {
        abort_unless(static::canAccess(), 403);
        $data = $this->form->getState();
        Act::try(fn () => \App\Erp\CompanyForm::save(Tenant::require(), $data)) && Notification::make()->title('Pengaturan disimpan.')->success()->send();
    }

    protected function getHeaderActions(): array
    {
        return [Act::make('baru', 'Perusahaan baru', 'heroicon-m-plus', function (array $data) {
            $c = CompanySetup::create(['name' => $data['nama'], 'parent_id' => $data['anak'] ? Tenant::id() : null], auth()->user());

            return redirect(filament()->getUrl($c));
        }, null, 'gray', [TextInput::make('nama')->label('Nama perusahaan')->required()->maxLength(150), Toggle::make('anak')->label('Anak perusahaan dari perusahaan ini')])->visible(fn () => Perm::role()?->permissions === ['*'] || auth()->user()->is_super)];
    }
}
