<?php

namespace App\Filament\Resources\Pengaturan;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Exceptions\BizException;
use App\Models\Role;
use App\Services\UserService;
use App\Support\Perm;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class RoleResource extends ErpResource
{
    protected static ?string $model = Role::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-key';

    public static ?string $module = 'pengaturan';

    public static ?string $cluster_ = 'Pengguna';

    public static int $order = 31;

    public static array $names = ['Peran', 'Peran & hak akses'];

    public static function fields(): array
    {
        return [
            F::text('name', 'Nama peran')->req()->search(),
            F::num('pengguna', 'Pengguna')->list()->column(fn ($c) => $c->state(fn (Role $record) => DB::table('company_user')->where('role_id', $record->id)->count())->sortable(false)),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        $sections = [Section::make()->schema([
            TextInput::make('name')->label('Nama peran')->required()->maxLength(100),
            Toggle::make('semua')->label('Akses penuh ke semua modul')->live()->inline(false),
        ])->columns(2)];
        $sections[] = Section::make('Hak akses per modul')->visible(fn (Get $get) => ! $get('semua'))->columns(['default' => 1, 'lg' => 2])->schema(collect(Perm::MODULES)->map(fn ($label, $key) => CheckboxList::make('izin.'.$key)->label($label)->options(Perm::ACTIONS)->columns(3)->bulkToggleable())->values()->all());

        return $schema->columns(1)->components($sections);
    }

    /** Ubah daftar izin tersimpan menjadi isian formulir. */
    public static function filling(array $data): array
    {
        $have = $data['permissions'] ?? [];
        $data['semua'] = in_array('*', $have, true);
        foreach (Perm::MODULES as $key => $label) {
            $data['izin'][$key] = array_values(array_filter(array_keys(Perm::ACTIONS), fn ($a) => in_array("$key.*", $have, true) || in_array("$key.$a", $have, true)));
        }

        return $data;
    }

    /** Kebalikannya: isian formulir menjadi daftar izin. */
    public static function saving(array $data): array
    {
        $list = [];
        if ($data['semua'] ?? false) {
            $list = ['*'];
        } else {
            foreach (array_intersect_key($data['izin'] ?? [], Perm::MODULES) as $module => $actions) {
                foreach (array_intersect((array) $actions, array_keys(Perm::ACTIONS)) as $a) {
                    $list[] = "$module.$a";
                }
            }
        }

        UserService::assertGrant($list);

        return ['name' => $data['name'], 'permissions' => $list];
    }

    /** Peran dengan hak lebih tinggi tidak bisa diubah oleh peran di bawahnya. */
    public static function locked(Model $record): bool
    {
        try {
            UserService::assertGrant($record->permissions ?? []);

            return false;
        } catch (BizException) {
            return true;
        }
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRole::route('/'),
            'create' => Pages\CreateRole::route('/baru'),
            'edit' => Pages\EditRole::route('/{record}/ubah'),
        ];
    }
}
