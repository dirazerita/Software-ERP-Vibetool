<?php

namespace App\Filament\Resources\Crm;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Exceptions\BizException;
use App\Filament\Resources\Penjualan\QuotationResource;
use App\Models\Lead;
use App\Models\LeadStage;
use App\Models\Partner;
use App\Services\DocumentService;
use App\Support\Perm;
use Filament\Forms\Components\TextInput;

class LeadResource extends ErpResource
{
    protected static ?string $model = Lead::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-user-plus';

    public static ?string $module = 'crm';

    public static ?string $cluster_ = 'Prospek';

    public static int $order = 20;

    public static array $names = ['Prospek', 'Prospek'];

    public static bool $importable = true;

    public static function fields(): array
    {
        return [
            F::text('name', 'Judul peluang')->req()->search(),
            F::text('company_name', 'Perusahaan')->search(),
            F::text('contact_name', 'Kontak'),
            F::text('email', 'Email')->more()->tune(fn ($c) => $c->email()),
            F::text('phone', 'Telepon / WhatsApp')->search(),
            F::select('source', 'Sumber', ['web' => 'Website', 'whatsapp' => 'WhatsApp', 'referensi' => 'Referensi', 'iklan' => 'Iklan', 'pameran' => 'Pameran', 'telepon' => 'Telepon', 'lain' => 'Lainnya'])->filter(),
            F::rel('lead_stage_id', 'Tahap', 'leadStage')->req()->filter()->default(fn () => LeadStage::orderBy('position')->value('id')),
            F::money('expected_revenue', 'Perkiraan nilai')->default(0)->total(),
            F::pct('probability', 'Peluang')->default(10),
            F::rel('user_id', 'Penanggung jawab', 'user')->filter()->default(fn () => auth()->id()),
            F::datetime('next_action_at', 'Tindak lanjut berikutnya')->filter(),
            F::rel('partner_id', 'Pelanggan', 'partner')->more(),
            F::area('notes', 'Catatan'),
        ];
    }

    public static function rowActions(): array
    {
        return [static::group([
            Act::make('pelanggan', 'Jadikan pelanggan', 'heroicon-m-user', function (Lead $record) {
                $partner = $record->partner ?? Partner::create(['name' => $record->company_name ?: ($record->contact_name ?: $record->name), 'contact_person' => $record->contact_name, 'email' => $record->email, 'phone' => $record->phone, 'whatsapp' => $record->phone]);
                $record->update(['partner_id' => $partner->id]);
            }, 'Pelanggan dibuat.')->visible(fn (Lead $record) => ! $record->partner_id && Perm::can('crm', 'ubah')),
            Act::make('penawaran', 'Buat penawaran', 'heroicon-m-document-text', function (Lead $record) {
                if (! $record->partner_id) {
                    throw new BizException('Jadikan pelanggan dulu.');
                }
                $doc = DocumentService::create('penawaran', ['partner_id' => $record->partner_id, 'reference' => $record->name], [['description' => $record->name, 'qty' => 1, 'price' => $record->expected_revenue]]);

                return redirect(QuotationResource::getUrl('edit', ['record' => $doc]));
            })->visible(fn () => Perm::can('penjualan', 'buat')),
            Act::make('menang', 'Tandai menang', 'heroicon-m-trophy', function (Lead $record) {
                $record->update(['lead_stage_id' => LeadStage::where('kind', 'menang')->value('id'), 'probability' => 100, 'closed_at' => now()]);
            }, 'Selamat, peluang dimenangkan.', 'success')->visible(fn () => Perm::can('crm', 'ubah')),
            Act::make('kalah', 'Tandai kalah', 'heroicon-m-x-circle', function (Lead $record, array $data) {
                $record->update(['lead_stage_id' => LeadStage::where('kind', 'kalah')->value('id'), 'probability' => 0, 'closed_at' => now(), 'lost_reason' => $data['alasan']]);
            }, 'Ditandai kalah.', 'danger', [TextInput::make('alasan')->label('Alasan kalah')->required()])->visible(fn () => Perm::can('crm', 'ubah')),
        ])];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLead::route('/'),
            'create' => Pages\CreateLead::route('/baru'),
            'view' => Pages\ViewLead::route('/{record}'),
            'edit' => Pages\EditLead::route('/{record}/ubah'),
        ];
    }
}
