<?php

namespace App\Filament\Pages\Crm;

use App\Erp\Act;
use App\Erp\ErpPage;
use App\Erp\Pick;
use App\Exceptions\BizException;
use App\Jobs\SendReply;
use App\Models\Conversation;
use App\Models\Document;
use App\Models\Lead;
use App\Models\LeadStage;
use App\Models\Partner;
use App\Models\QuickReply;
use App\Services\AgentService;
use App\Services\AiClient;
use App\Services\InboxService;
use App\Services\MailboxService;
use App\Support\Perm;
use App\Support\Tenant;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Livewire\Attributes\Url;

class KotakMasuk extends ErpPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-inbox-stack';

    protected static ?string $slug = 'kotak-masuk';

    public static ?string $module = 'crm';

    public static ?string $cluster_ = 'Kotak masuk';

    public static int $order = 1;

    public static string $label = 'Kotak masuk';

    protected string $view = 'erp.kotak-masuk';

    #[Url(as: 'pesan')]
    public ?int $buka = null;

    #[Url]
    public string $saring = 'terbuka';

    #[Url]
    public string $saluran = '';

    public string $cari = '';

    public string $balasan = '';

    public bool $catatan = false;

    public int $tampil = 50;

    public static function getNavigationBadge(): ?string
    {
        $n = Tenant::id() && Perm::can('crm') ? Conversation::where('status', 'terbuka')->where('unread', '>', 0)->count() : 0;

        return $n ? (string) $n : null;
    }

    protected function aktif(): ?Conversation
    {
        return $this->buka ? Conversation::with('partner', 'user', 'marketplaceShop')->find($this->buka) : null;
    }

    protected function must(): Conversation
    {
        Perm::authorize('crm', 'buat');

        return $this->aktif() ?? throw new BizException('Pilih dulu percakapannya.');
    }

    public function pilih(?int $id): void
    {
        $this->buka = $id;
        $this->tampil = 50;
        $this->reset('balasan', 'catatan');
    }

    public function kirim(): void
    {
        $this->validate(['balasan' => 'required|string|max:4000'], [], ['balasan' => 'balasan']);
        Act::try(fn () => $this->catatan ? InboxService::note($this->must(), $this->balasan) : InboxService::reply($this->must(), $this->balasan)) && $this->reset('balasan');
    }

    public function pakai(int $id): void
    {
        $this->balasan = str_replace('{nama}', $this->aktif()?->name ?? '', (string) QuickReply::where('is_active', true)->find($id)?->body);
    }

    public function sarankan(): void
    {
        Act::try(function () {
            $this->balasan = AgentService::suggestReply($this->must());
            $this->catatan = false;
        });
    }

    public function ambil(): void
    {
        Act::try(fn () => $this->must()->update(['user_id' => auth()->id()]));
    }

    public function ubahStatus(): void
    {
        Act::try(function () {
            $c = $this->must();
            $c->update(['status' => $c->status === 'selesai' ? 'terbuka' : 'selesai', 'unread' => 0]);
        });
    }

    public function ulangi(int $id): void
    {
        Act::try(function () use ($id) {
            $m = $this->must()->messages()->where('status', 'gagal')->findOrFail($id);
            $m->update(['status' => 'antre', 'error' => null]);
            SendReply::dispatch($m->id);
        });
    }

    protected function getHeaderActions(): array
    {
        $ada = fn () => (bool) $this->aktif();
        $files = fn () => $this->aktif()?->messages()->whereNotNull('file')->latest('id')->limit(5)->get()->map(fn ($m) => ['path' => $m->file, 'nama' => $m->file_name ?: 'berkas', 'mime' => $m->mime])->all() ?? [];
        $last = fn () => (string) $this->aktif()?->messages()->where('direction', 'masuk')->latest('id')->limit(6)->pluck('body')->filter()->reverse()->implode("\n");

        return [
            ActionGroup::make([
                Act::make('mitra', 'Hubungkan ke pelanggan', 'heroicon-m-user', fn (array $data) => $this->must()->update(['partner_id' => $data['partner_id']]) ? 'Pelanggan terhubung.' : null, null, 'gray', [
                    Select::make('partner_id')->label('Pelanggan')->searchable()->required()->getSearchResultsUsing(fn (string $search) => Partner::whereLike('name', "%$search%")->limit(30)->pluck('name', 'id'))->getOptionLabelUsing(fn ($value) => Partner::find($value)?->name),
                ])->visible($ada),
                Act::make('mitraBaru', 'Jadikan pelanggan baru', 'heroicon-m-user-plus', function () {
                    $c = $this->must();
                    Perm::authorize('penjualan', 'buat');
                    $mail = str_contains((string) $c->handle, '@');
                    $c->update(['partner_id' => Partner::create(['name' => $c->name, 'kind' => 'pribadi', 'is_customer' => true, 'email' => $mail ? $c->handle : null, 'whatsapp' => $mail ? null : $c->handle])->id]);
                }, 'Pelanggan ditambahkan.', 'gray', [], true)->visible(fn () => $ada() && ! $this->aktif()->partner_id && Perm::can('penjualan', 'buat')),
                Act::make('prospek', 'Buat prospek', 'heroicon-m-funnel', function () {
                    $c = $this->must();
                    $mail = str_contains((string) $c->handle, '@');
                    $l = Lead::create(['name' => 'Pesan dari '.$c->name, 'contact_name' => $c->name, 'partner_id' => $c->partner_id, 'email' => $mail ? $c->handle : null, 'phone' => $mail ? null : $c->handle, 'source' => InboxService::CHANNELS[$c->channel], 'user_id' => auth()->id(), 'lead_stage_id' => LeadStage::orderBy('position')->value('id')]);

                    return 'Prospek '.$l->label().' dibuat.';
                }, null, 'gray', [], true)->visible($ada),
                Act::make('tiket', 'Buat tiket', 'heroicon-m-ticket', fn () => 'Tiket '.InboxService::toTicket($this->must())->number.' dibuat.', null, 'gray', [], true)->visible($ada),
                Act::make('aiPesanan', 'Susun pesanan dengan AI', 'heroicon-m-sparkles', function () use ($last, $files) {
                    Perm::authorize('penjualan', 'buat');
                    AgentService::start('pesanan', $last(), $files(), 'pengguna', $this->must());
                }, 'Agen sedang menyusun. Hasilnya ada di Laporan > Agen AI.', 'gray', [], 'Isi percakapan ini dikirim ke layanan AI dengan kunci API perusahaan Anda.')->visible(fn () => $ada() && AiClient::ready() && Perm::can('penjualan', 'buat')),
                Act::make('tugaskan', 'Serahkan ke rekan', 'heroicon-m-arrow-right-circle', fn (array $data) => $this->must()->update(['user_id' => $data['user_id']]) ? 'Percakapan diserahkan.' : null, null, 'gray', [Select::make('user_id')->label('Rekan')->options(fn () => Pick::users())->searchable()->required()])->visible($ada),
            ])->label('Tindakan')->button()->color('gray')->visible(fn () => $ada() && Perm::can('crm', 'buat')),
            Act::make('tarik', 'Periksa email', 'heroicon-m-arrow-path', fn () => MailboxService::pull().' email baru.')->visible(fn () => MailboxService::ready()),
        ];
    }

    protected function getViewData(): array
    {
        $aktif = $this->aktif();
        $aktif?->unread && $aktif->update(['unread' => 0]);
        $q = trim($this->cari);
        $daftar = Conversation::with('user:id,name')->when($this->saring === 'saya', fn ($x) => $x->where('user_id', auth()->id())->where('status', 'terbuka'))->when($this->saring === 'terbuka', fn ($x) => $x->where('status', 'terbuka'))->when($this->saring === 'selesai', fn ($x) => $x->where('status', 'selesai'))
            ->when($this->saluran !== '', fn ($x) => $x->where('channel', $this->saluran))->when($q !== '', fn ($x) => $x->where(fn ($y) => $y->whereLike('name', "%$q%")->orWhereLike('handle', "%$q%")->orWhereHas('messages', fn ($m) => $m->whereLike('body', "%$q%"))))
            ->latest('last_message_at')->limit(100)->get();
        $dokumen = $aktif?->partner_id && Perm::can('penjualan') ? Document::whereIn('type', ['pesanan_jual', 'faktur_jual'])->where('partner_id', $aktif->partner_id)->whereIn('status', ['terbuka', 'selesai'])->latest('date')->limit(5)->get() : collect();

        return [
            'daftar' => $daftar, 'aktif' => $aktif, 'isi' => $aktif ? $aktif->messages()->with('user:id,name')->latest('at')->latest('id')->limit($this->tampil)->get()->reverse() : collect(),
            'cepat' => QuickReply::where('is_active', true)->orderBy('shortcut')->pluck('shortcut', 'id'), 'dokumen' => $dokumen, 'tutup' => $aktif && InboxService::closedWindow($aktif), 'ai' => AiClient::ready(), 'boleh' => Perm::can('crm', 'buat'),
        ];
    }
}
