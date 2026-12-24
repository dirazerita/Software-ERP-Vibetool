<?php

namespace App\Filament\Resources\Layanan;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\ServiceOrder;
use App\Models\Ticket;
use App\Services\PortalService;
use App\Services\ProjectService;
use App\Support\Perm;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Illuminate\Database\Eloquent\Model;

class TicketResource extends ErpResource
{
    protected static ?string $model = Ticket::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-lifebuoy';

    public static ?string $module = 'layanan';

    public static ?string $cluster_ = 'Bantuan';

    public static int $order = 10;

    public static array $names = ['Tiket', 'Tiket'];

    public static function fields(): array
    {
        return [
            F::text('number', 'Nomor')->list()->search(),
            F::text('subject', 'Perihal')->req()->search(),
            F::rel('partner_id', 'Pelanggan', 'partner')->filter(),
            F::text('contact_name', 'Nama kontak'),
            F::text('contact_email', 'Email kontak')->form()->tune(fn ($c) => $c->email()),
            F::select('channel', 'Saluran', ['web' => 'Web', 'whatsapp' => 'WhatsApp', 'telepon' => 'Telepon', 'email' => 'Email', 'portal' => 'Portal'])->default('web')->filter(),
            F::text('category', 'Kategori'),
            F::select('priority', 'Prioritas', ['rendah' => 'Rendah', 'sedang' => 'Sedang', 'tinggi' => 'Tinggi', 'mendesak' => 'Mendesak'])->req()->default('sedang')->filter(),
            F::rel('employee_id', 'Petugas', 'employee')->filter(),
            F::select('status', 'Status', ['baru' => 'Baru', 'proses' => 'Diproses', 'menunggu' => 'Menunggu pelanggan', 'selesai' => 'Selesai'])->default('baru')->filter(),
            F::datetime('sla_due_at', 'Batas SLA')->list()->column(fn ($c) => $c->color(fn (Ticket $record) => $record->status !== 'selesai' && $record->sla_due_at && $record->sla_due_at < now() ? 'danger' : null)),
            F::num('rating', 'Nilai')->list(),
            F::area('description', 'Keterangan'),
        ];
    }

    public static function store(array $data): Model
    {
        return ProjectService::createTicket($data);
    }

    public static function saved(Model $record): void
    {
        if ($record->status === 'selesai' && ! $record->resolved_at) {
            $record->update(['resolved_at' => now()]);
        }
    }

    public static function viewActions(): array
    {
        return [
            Act::make('balas', 'Balas pelanggan', 'heroicon-m-chat-bubble-left-right', fn (Ticket $record, array $data) => PortalService::replyTicket($record, $data['pesan']), 'Balasan dikirim dan tampil di halaman tiket pelanggan.', 'primary', [Textarea::make('pesan')->label('Pesan')->rows(5)->required()])->visible(fn () => Perm::can('layanan', 'proses')),
            Act::make('servis', 'Buat servis lapangan', 'heroicon-m-wrench-screwdriver', function (Ticket $record) {
                $s = ServiceOrder::create(['ticket_id' => $record->id, 'partner_id' => $record->partner_id, 'title' => $record->subject, 'description' => $record->description, 'address' => $record->partner?->address, 'scheduled_at' => now()->addDay()]);

                return redirect(ServiceOrderResource::getUrl('edit', ['record' => $s]));
            })->visible(fn () => Perm::can('layanan', 'buat')),
            Act::make('selesai', 'Selesai', 'heroicon-m-check', fn (Ticket $record) => $record->update(['status' => 'selesai', 'resolved_at' => now()]) ? 'Tiket selesai.' : null, null, 'success')->visible(fn (Ticket $record) => $record->status !== 'selesai' && Perm::can('layanan', 'proses')),
            Action::make('publik')->label('Halaman pelanggan')->icon('heroicon-m-link')->color('gray')->url(fn (Ticket $record) => route('tiket.lihat', $record->token))->openUrlInNewTab(),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTicket::route('/'),
            'create' => Pages\CreateTicket::route('/baru'),
            'view' => Pages\ViewTicket::route('/{record}'),
            'edit' => Pages\EditTicket::route('/{record}/ubah'),
        ];
    }
}
