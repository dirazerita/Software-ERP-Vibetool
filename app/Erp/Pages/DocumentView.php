<?php

namespace App\Erp\Pages;

use App\Erp\Act;
use App\Erp\DocumentResource;
use App\Erp\Pick;
use App\Filament\Resources\Penjualan\ShipmentResource;
use App\Filament\Resources\Persediaan\PickingResource;
use App\Jobs\SendOutbox;
use App\Models\Document;
use App\Models\Journal;
use App\Models\Partner;
use App\Models\Payment;
use App\Models\RfqBid;
use App\Services\AccountingService;
use App\Services\ApprovalService;
use App\Services\AutomationService;
use App\Services\CoretaxService;
use App\Services\CourierService;
use App\Services\DocumentService;
use App\Services\DropshipService;
use App\Services\GatewayService;
use App\Services\MekariService;
use App\Services\PaymentService;
use App\Services\PriceService;
use App\Services\PurchaseService;
use App\Services\WarehouseService;
use App\Support\Perm;
use App\Support\Rp;
use App\Support\Tenant;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;

/** Halaman satu dokumen: isi, tindakan lanjutan, dokumen terkait, jurnal, dan diskusi. */
abstract class DocumentView extends ViewRecord
{
    protected string $view = 'erp.dokumen';

    public function getTitle(): string|Htmlable
    {
        return $this->record->number;
    }

    protected function getHeaderActions(): array
    {
        $r = static::getResource();
        $module = DocumentService::config($this->record->type)['module'];
        $can = fn (string $a = 'proses') => Perm::can($module, $a);
        $doc = fn (): Document => $this->record;
        $open = fn () => in_array($doc()->status, ['terbuka', 'selesai'], true);
        $invoice = in_array($doc()->type, ['faktur_jual', 'faktur_beli'], true);

        $next = [];
        foreach (DocumentService::config($doc()->type)['to'] as $to) {
            $target = DocumentService::config($to)['module'];
            $next[] = Act::make('ke_'.$to, DocumentService::label($to), 'heroicon-m-arrow-right', function (Document $record) use ($to) {
                $new = DocumentService::convert($record->refresh(), $to);

                return redirect(DocumentResource::for($to)::getUrl('edit', ['record' => $new]));
            })->visible(fn () => $open() && Perm::can($target, 'buat') && ! $doc()->is_dp);
        }
        if (in_array($doc()->type, ['pesanan_jual', 'pesanan_beli'], true)) {
            $next[] = Act::make('uang_muka', 'Faktur uang muka', 'heroicon-m-banknotes', fn (Document $record, array $data) => redirect(DocumentResource::link(DocumentService::downPayment($record, (float) $data['jumlah']))), null, 'gray', [
                TextInput::make('jumlah')->label('Nilai uang muka (sebelum pajak)')->numeric()->prefix('Rp')->required()->default(fn () => round($doc()->subtotal * 0.3)),
            ])->visible(fn () => $doc()->status === 'terbuka' && $can('buat'));
        }
        foreach (['pesanan_jual' => ['ambil' => 'Tugas ambil barang'], 'pengiriman' => ['kemas' => 'Tugas kemas'], 'penerimaan' => ['simpan' => 'Tugas simpan ke rak']][$doc()->type] ?? [] as $kind => $label) {
            $next[] = Act::make('gudang_'.$kind, $label, 'heroicon-m-clipboard-document-list', fn (Document $record) => redirect(PickingResource::getUrl('view', ['record' => WarehouseService::createFrom($record, $kind)])))->visible(fn () => $open() && Perm::can('persediaan', 'buat'));
        }

        if ($doc()->type === 'pesanan_jual') {
            $next[] = Act::make('dropship', 'Dropship ke pemasok', 'heroicon-m-truck', function (Document $record) {
                $made = DropshipService::order($record);

                return redirect($made->count() === 1 ? DocumentResource::for('pesanan_beli')::getUrl('edit', ['record' => $made[0]]) : DocumentResource::for('pesanan_beli')::getUrl('index'));
            }, null, 'gray', [], 'Pesanan pembelian dibuat untuk tiap pemasok, dengan alamat kirim pelanggan.')->visible(fn () => $doc()->status === 'terbuka' && Perm::can('pembelian', 'buat'));
        }
        if ($doc()->type === 'pesanan_beli' && ! empty($doc()->meta['dropship'])) {
            $next[] = Act::make('dropship_kirim', 'Sudah dikirim pemasok', 'heroicon-m-check-badge', fn (Document $record, array $data) => 'Surat jalan '.DropshipService::shipped($record, $data['kurir'] ?? null, $data['resi'] ?? null)->number.' dibuat.', null, 'success', [TextInput::make('kurir')->label('Kurir')->maxLength(60), TextInput::make('resi')->label('No. resi')->maxLength(60)])
                ->visible(fn () => $doc()->status === 'terbuka' && $can());
        }
        if ($doc()->type === 'pengiriman') {
            $next[] = Act::make('kurir', 'Kirim lewat kurir', 'heroicon-m-paper-airplane', fn (Document $record) => redirect(ShipmentResource::getUrl('view', ['record' => CourierService::fromDocument($record)])))->visible(fn () => $open() && Perm::can('penjualan', 'buat'));
        }

        return array_values(array_filter([
            Act::make('posting', in_array($doc()->type, ['penawaran', 'pesanan_jual', 'pesanan_beli', 'permintaan_beli', 'rfq'], true) ? 'Konfirmasi' : 'Posting', 'heroicon-m-check', function (Document $record) {
                $done = DocumentService::submit($record);

                return $done->status === 'menunggu' ? 'Dikirim untuk persetujuan.' : DocumentService::label($record->type).' '.$record->number.' diposting.';
            }, null, 'success', [], in_array($doc()->type, ['pengiriman', 'penerimaan', 'faktur_jual', 'faktur_beli', 'retur_jual', 'retur_beli'], true) ? 'Stok dan jurnal akan langsung berubah.' : 'Dokumen tidak bisa diubah lagi setelah ini.')
                ->visible(fn () => in_array($doc()->status, ['draft', 'ditolak'], true) && $can()),
            $next ? ActionGroup::make($next)->label('Lanjutkan')->icon('heroicon-m-forward')->button()->color('primary')->visible($open) : null,
            $invoice ? Act::make('bayar', $doc()->type === 'faktur_jual' ? 'Terima pembayaran' : 'Bayar', 'heroicon-m-banknotes', function (Document $record, array $data) {
                $p = PaymentService::create([
                    'type' => $record->type === 'faktur_jual' ? 'terima' : 'bayar', 'partner_id' => $record->partner_id, 'account_id' => $data['metode'] === 'giro' ? null : $data['account_id'], 'method' => $data['metode'], 'date' => $data['tanggal'], 'amount' => $data['jumlah'],
                    'withholding' => $data['pph'] ?? 0, 'charge' => $data['biaya'] ?? 0, 'reference' => $data['ref'] ?? null, 'giro_number' => $data['metode'] === 'giro' ? $data['ref'] : null, 'currency' => $record->currency, 'rate' => $record->currency === 'IDR' ? 1 : PriceService::rate($record->currency, $data['tanggal']), 'branch_id' => $record->branch_id,
                ], [$record->id => (float) $data['jumlah']]);

                return $p->status === 'menunggu' ? "{$p->number} menunggu persetujuan." : "{$p->number} diposting.";
            }, null, 'success', [
                TextInput::make('jumlah')->label('Jumlah')->numeric()->required()->default(fn () => round($doc()->total - $doc()->paid, 2)),
                DatePicker::make('tanggal')->label('Tanggal')->default(now())->required(),
                Select::make('metode')->label('Cara bayar')->options(PaymentService::METHODS)->default('transfer')->required()->live(),
                Pick::cash(),
                TextInput::make('pph')->label('Potongan PPh (bila ada)')->numeric()->default(0),
                TextInput::make('biaya')->label('Biaya bank')->numeric()->default(0),
                TextInput::make('ref')->label('Referensi / nomor giro'),
            ])->visible(fn () => $doc()->status === 'terbuka' && Perm::can('akuntansi', 'proses')) : null,
            $doc()->type === 'rfq' ? Act::make('undang', 'Undang pemasok', 'heroicon-m-user-plus', fn (Document $record, array $data) => PurchaseService::invite($record, $data['pemasok']).' pemasok diundang.', null, 'primary', [
                Select::make('pemasok')->label('Pemasok')->multiple()->searchable()->required()->options(fn () => Partner::where('is_vendor', true)->where('is_blocked', false)->orderBy('name')->pluck('name', 'id')),
            ])->visible(fn () => $doc()->status === 'terbuka' && $can()) : null,
            $doc()->type === 'penawaran' ? Act::make('ditolak', 'Ditolak pelanggan', 'heroicon-m-hand-thumb-down', fn (Document $record, array $data) => $record->update(['status' => 'ditolak', 'meta' => array_merge($record->meta ?? [], ['alasan' => $data['alasan']])]) ? 'Penawaran ditandai ditolak.' : null, null, 'gray', [TextInput::make('alasan')->label('Alasan')->required()])->visible(fn () => $doc()->status === 'terbuka' && $can()) : null,
            ActionGroup::make(array_values(array_filter([
                Action::make('cetak')->label('Cetak / PDF')->icon('heroicon-m-printer')->url(fn () => route('cetak.dokumen', $doc()))->openUrlInNewTab(),
                Act::make('kirim', 'Kirim ke '.($r::sell() ? 'pelanggan' : 'pemasok'), 'heroicon-m-paper-airplane', function (Document $record, array $data) {
                    AutomationService::queue($data['saluran'], $data['tujuan'], DocumentService::label($record->type).' '.$record->number, $data['pesan'], $record);
                }, 'Masuk antrean kirim. Lihat hasilnya di CRM > Pesan keluar.', 'gray', [
                    Select::make('saluran')->label('Lewat')->options(['email' => 'Email', 'whatsapp' => 'WhatsApp'])->default('email')->required()->live()->afterStateUpdated(fn ($state, $set) => $set('tujuan', $state === 'email' ? $doc()->partner?->email : ($doc()->partner?->whatsapp ?: $doc()->partner?->phone))),
                    TextInput::make('tujuan')->label('Tujuan')->default(fn () => $doc()->partner?->email)->required(),
                    Textarea::make('pesan')->label('Pesan')->rows(6)->required()->default(fn () => $this->messageText()),
                ])->visible(fn () => $open() && $can()),
                Action::make('wa')->label('Buka WhatsApp')->icon('heroicon-m-chat-bubble-left-ellipsis')->url(fn () => 'https://wa.me/'.SendOutbox::phone($doc()->partner?->whatsapp ?: $doc()->partner?->phone).'?text='.rawurlencode($this->messageText()))->openUrlInNewTab()->visible(fn () => $open() && ($doc()->partner?->whatsapp || $doc()->partner?->phone)),
                Action::make('publik')->label('Halaman untuk pelanggan')->icon('heroicon-m-link')->url(fn () => route('dokumen.publik', $doc()->token))->openUrlInNewTab()->visible(fn () => $open() && in_array($doc()->type, ['penawaran', 'faktur_jual', 'pesanan_jual'], true)),
                $doc()->type === 'faktur_jual' ? Act::make('gateway', 'Buat tautan bayar', 'heroicon-m-credit-card', function (Document $record) {
                    GatewayService::createLink($record);
                }, 'Tautan bayar siap di halaman pelanggan.')->visible(fn () => $doc()->status === 'terbuka' && GatewayService::enabled() && $can()) : null,
                $doc()->type === 'faktur_jual' ? Act::make('xml', 'XML Coretax', 'heroicon-m-document-arrow-down', function (Document $record) {
                    $xml = CoretaxService::invoices(collect([$record]));

                    return response()->streamDownload(fn () => print ($xml), str_replace('/', '-', $record->number).'.xml');
                })->visible(fn () => $open() && $doc()->tax_total > 0) : null,
                $doc()->type === 'faktur_jual' ? Act::make('efaktur', $doc()->tax_external_id && ! in_array($doc()->tax_status, ['batal', 'ditolak'], true) ? 'Periksa status e-Faktur' : 'Kirim e-Faktur ke DJP', 'heroicon-m-cloud-arrow-up', fn (Document $record) => MekariService::submitTax($record), null, 'gray', [], $doc()->tax_external_id ? false : 'Faktur pajak dibuat dan langsung dimintakan persetujuan DJP lewat Klikpajak.')
                    ->visible(fn () => $open() && $doc()->tax_total > 0 && $doc()->tax_status !== 'disetujui' && MekariService::ready() && Perm::can('akuntansi', 'proses')) : null,
                $doc()->type === 'faktur_jual' ? Act::make('batal_efaktur', 'Batalkan e-Faktur', 'heroicon-m-cloud', fn (Document $record) => MekariService::cancelTax($record), null, 'danger', [], 'Pembatalan dikirim ke DJP lewat Klikpajak.')
                    ->visible(fn () => $doc()->tax_status === 'disetujui' && MekariService::ready() && Perm::can('akuntansi', 'proses')) : null,
                in_array($doc()->type, ['pesanan_jual', 'faktur_jual', 'penawaran'], true) ? Act::make('promo', 'Terapkan promo', 'heroicon-m-gift', fn (Document $record) => ($n = DocumentService::applyPromo($record)) ? 'Promo dipakai: '.implode(', ', $n).'.' : 'Tidak ada promo yang cocok.')->visible(fn () => $doc()->status === 'draft' && $can('ubah')) : null,
                Act::make('salin', 'Salin jadi draf baru', 'heroicon-m-document-duplicate', fn (Document $record) => redirect($r::getUrl('edit', ['record' => AccountingService::copyDocument($record->load('lines'))])))->visible(fn () => $can('buat')),
                Act::make('batal', 'Batalkan dokumen', 'heroicon-m-x-circle', fn (Document $record, array $data) => DocumentService::cancel($record, $data['alasan']), 'Dokumen dibatalkan. Stok dan jurnalnya dikembalikan.', 'danger', [TextInput::make('alasan')->label('Alasan')->required()])->visible(fn () => in_array($doc()->status, ['terbuka', 'selesai', 'menunggu'], true) && $can()),
            ])))->label('Lainnya')->icon('heroicon-m-ellipsis-horizontal')->button()->color('gray')->outlined(),
            EditAction::make()->color('gray')->visible(fn () => $r::canEdit($this->record)),
            DeleteAction::make()->outlined()->visible(fn () => $r::canDelete($this->record))->using(fn ($record) => $r::remove($record))->successRedirectUrl($r::getUrl('index')),
        ]));
    }

    public function messageText(): string
    {
        $d = $this->record;
        $lines = ['Yth. '.($d->partner?->name ?? 'Bapak/Ibu').',', '', DocumentService::label($d->type).' '.$d->number.' tanggal '.$d->date->format('d/m/Y').' senilai '.Rp::f($d->total, $d->currency).'.'];
        if ($d->type === 'faktur_jual' && $d->status === 'terbuka') {
            $lines[] = 'Sisa tagihan '.Rp::f($d->total - $d->paid, $d->currency).($d->due_date ? ', jatuh tempo '.$d->due_date->format('d/m/Y') : '').'.';
        }
        if (in_array($d->type, ['penawaran', 'faktur_jual', 'pesanan_jual'], true)) {
            $lines[] = 'Lihat rinciannya di: '.route('dokumen.publik', $d->token);
        }

        return implode("\n", [...$lines, '', 'Terima kasih,', Tenant::get()?->name]);
    }

    /** Keputusan persetujuan dari halaman dokumen. */
    public function decide(int $approvalId, bool $yes): void
    {
        $approval = $this->record->approvals()->findOrFail($approvalId);
        Act::try(fn () => ApprovalService::decide($approval, $yes)) && Notification::make()->title($yes ? 'Disetujui.' : 'Ditolak.')->success()->send();
        $this->redirect(DocumentResource::link($this->record));
    }

    public function awardBid(int $bidId): void
    {
        abort_unless(Perm::can('pembelian', 'proses'), 403);
        $bid = RfqBid::where('document_id', $this->record->id)->findOrFail($bidId);
        $po = null;
        if (Act::try(function () use ($bid, &$po) {
            $po = PurchaseService::award($bid);
        })) {
            $this->redirect(DocumentResource::link($po));
        }
    }

    protected function getViewData(): array
    {
        $doc = $this->record->load(['lines.product', 'lines.unit', 'lines.tax', 'partner', 'warehouse', 'branch', 'project', 'salesperson', 'source', 'approvals.role', 'approvals.user']);

        return [
            'doc' => $doc,
            'priced' => static::getResource()::priced(),
            'journals' => Journal::with('lines.account')->where('source_type', Document::class)->where('source_id', $doc->id)->orderBy('id')->get(),
            'children' => Document::where('source_id', $doc->id)->orderBy('id')->get(),
            'payments' => Payment::whereHas('allocations', fn ($q) => $q->where('document_id', $doc->id))->with(['allocations' => fn ($q) => $q->where('document_id', $doc->id)])->get(),
            'bids' => $doc->type === 'rfq' ? RfqBid::with('partner', 'lines')->where('document_id', $doc->id)->get() : collect(),
        ];
    }
}
