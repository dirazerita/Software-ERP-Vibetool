<?php

namespace App\Filament\Pages;

use App\Erp\Act;
use App\Erp\ErpPage;
use App\Models\ChatMessage;
use App\Models\ChatRoom;
use App\Services\ChatService;
use App\Support\Tenant;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;

class Obrolan extends ErpPage
{
    use WithFileUploads;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?string $slug = 'obrolan';

    public static string $label = 'Obrolan';

    protected string $view = 'erp.obrolan';

    #[Url(as: 'ruang')]
    public ?int $ruang = null;

    public string $pesan = '';

    public string $cari = '';

    public int $tampil = 50;

    public $berkas = null;

    public function mount(): void
    {
        $this->ruang && ! ChatService::rooms()->contains('id', $this->ruang) && $this->ruang = null;
    }

    public function buka(int $id): void
    {
        ChatService::member($id);
        $this->ruang = $id;
        $this->tampil = 50;
        $this->reset('pesan', 'cari', 'berkas');
    }

    public function tutup(): void
    {
        $this->ruang = null;
    }

    public function kirim(): void
    {
        if (! $this->ruang) {
            return;
        }
        $this->validate(['pesan' => 'nullable|string|max:5000', 'berkas' => 'nullable|file|max:20480|extensions:pdf,png,jpg,jpeg,webp,gif,doc,docx,xls,xlsx,csv,ppt,pptx,txt,zip'], [], ['pesan' => 'pesan', 'berkas' => 'berkas']);
        ChatService::member($this->ruang);
        Act::try(function () {
            $path = $this->berkas?->store('berkas/'.Tenant::id(), 'local');
            ChatService::send($this->ruang, $this->pesan, $path ?: null, $this->berkas ? mb_substr($this->berkas->getClientOriginalName(), 0, 200) : null);
        }) && $this->reset('pesan', 'berkas');
        $this->dispatch('pesan-terkirim');
    }

    public function hapus(int $id): void
    {
        ChatService::remove($id);
    }

    protected function getHeaderActions(): array
    {
        $people = fn () => ChatService::people()->pluck('name', 'id');
        $room = fn () => $this->ruang ? ChatRoom::with('members')->find($this->ruang) : null;
        $mine = fn () => ($r = $room()) && $r->kind === 'grup' && (int) $r->user_id === (int) auth()->id();

        return [
            Act::make('anggota', 'Anggota', 'heroicon-m-user-plus', fn (array $data) => ChatService::setMembers($room(), $data['anggota']), 'Anggota grup diperbarui.', 'gray', [CheckboxList::make('anggota')->label('Anggota')->options($people)->default(fn () => $room()?->members->pluck('user_id')->all())->columns(2)->searchable()])->visible($mine),
            Act::make('keluar', 'Keluar grup', 'heroicon-m-arrow-right-start-on-rectangle', function () use ($room) {
                ChatService::leave($room());
                $this->ruang = null;
            }, 'Anda keluar dari grup.', 'gray', [], true)->visible(fn () => $room()?->kind === 'grup'),
            Act::make('grup', 'Buat grup', 'heroicon-m-user-group', fn (array $data) => $this->ruang = ChatService::group($data['nama'], $data['anggota'])->id, null, 'gray', [TextInput::make('nama')->label('Nama grup')->required()->maxLength(100), CheckboxList::make('anggota')->label('Anggota')->options($people)->required()->columns(2)->searchable()]),
            Act::make('baru', 'Obrolan baru', 'heroicon-m-plus', fn (array $data) => $this->ruang = ChatService::direct((int) $data['orang'])->id, null, 'primary', [Select::make('orang')->label('Dengan siapa')->options($people)->searchable()->required()]),
        ];
    }

    protected function getViewData(): array
    {
        $this->ruang && ChatService::read($this->ruang);
        $rooms = ChatService::rooms();
        $q = trim($this->cari);

        return [
            'daftar' => $rooms, 'aktif' => $rooms->firstWhere('id', $this->ruang),
            'isi' => $this->ruang ? ChatMessage::with('user:id,name')->where('chat_room_id', $this->ruang)->when($q !== '', fn ($x) => $x->whereLike('body', "%$q%"))->latest('id')->limit($this->tampil)->get()->reverse() : collect(),
        ];
    }
}
