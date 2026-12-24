<?php

namespace App\Livewire;

use App\Models\Attachment;
use App\Models\BaseModel;
use App\Models\Employee;
use App\Models\Ticket;
use App\Services\PortalService;
use App\Support\Perm;
use App\Support\Tenant;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/** Panel diskusi, aktivitas, lampiran, dan jejak perubahan di bawah setiap data. */
class Catatan extends Component
{
    use WithFileUploads;

    public const KINDS = ['tugas' => 'Tugas', 'telepon' => 'Telepon', 'rapat' => 'Rapat', 'kunjungan' => 'Kunjungan', 'email' => 'Email'];

    #[Locked]
    public string $kelas;

    #[Locked]
    public int $nomor;

    #[Locked]
    public string $modul;

    public string $tab = 'diskusi';

    public string $pesan = '';

    public bool $publik = false;

    public array $aktivitas = ['kind' => 'tugas', 'title' => '', 'due_at' => ''];

    public $berkas = null;

    protected function record(): BaseModel
    {
        abort_unless(is_subclass_of($this->kelas, BaseModel::class) && Perm::can($this->modul), 403);

        return $this->kelas::findOrFail($this->nomor);
    }

    public function kirim(): void
    {
        $this->validate(['pesan' => 'required|string|max:5000'], [], ['pesan' => 'pesan']);
        $r = $this->record();
        if ($r instanceof Ticket && $this->publik) {
            PortalService::replyTicket($r, $this->pesan);
        } else {
            $r->comments()->create(['user_id' => auth()->id(), 'body' => $this->pesan]);
        }
        $this->pesan = '';
    }

    public function jadwalkan(): void
    {
        $data = $this->validate(['aktivitas.kind' => 'required|in:'.implode(',', array_keys(self::KINDS)), 'aktivitas.title' => 'required|string|max:200', 'aktivitas.due_at' => 'required|date'], [], ['aktivitas.title' => 'kegiatan', 'aktivitas.due_at' => 'waktu'])['aktivitas'];
        $this->record()->activities()->create($data + ['user_id' => auth()->id()]);
        $this->reset('aktivitas');
    }

    public function beres(int $id): void
    {
        $this->record()->activities()->findOrFail($id)->update(['done_at' => now()]);
    }

    public function updatedBerkas(): void
    {
        $this->validate(['berkas' => 'file|max:20480|extensions:pdf,png,jpg,jpeg,webp,gif,doc,docx,xls,xlsx,csv,ppt,pptx,txt,zip,xml'], [], ['berkas' => 'berkas']);
        $r = $this->record();
        $path = $this->berkas->store('berkas/'.Tenant::id(), 'local');
        $r->attachments()->create(['user_id' => auth()->id(), 'name' => mb_substr($this->berkas->getClientOriginalName(), 0, 200), 'path' => $path, 'size' => $this->berkas->getSize()]);
        $this->berkas = null;
        Notification::make()->title('Berkas disimpan.')->success()->send();
    }

    public function unduh(int $id)
    {
        $a = $this->record()->attachments()->findOrFail($id);

        return Storage::disk('local')->download($a->path, $a->name);
    }

    public function hapusBerkas(int $id): void
    {
        $r = $this->record();
        /** @var Attachment $a */
        $a = $r->attachments()->findOrFail($id);
        abort_unless($a->user_id === auth()->id() || Perm::can($this->modul, 'hapus'), 403);
        Storage::disk('local')->delete($a->path);
        $a->delete();
    }

    public function render()
    {
        $r = $this->record();

        return view('livewire.catatan', [
            'diskusi' => $r->comments()->with('user')->limit(100)->get(), 'kegiatan' => $r->activities()->with('user')->get(), 'lampiran' => $r->attachments()->with('user')->get(),
            'jejak' => $this->tab === 'jejak' ? $this->jejak($r) : collect(), 'tiket' => $r instanceof Ticket,
        ]);
    }

    /** Gaji dan rekening karyawan hanya tampil untuk yang boleh membuka penggajian. */
    protected function jejak($record)
    {
        $logs = $record->audits()->with('user')->limit(50)->get();
        if ($record instanceof Employee && ! Perm::can('penggajian')) {
            $logs->each(fn ($log) => $log->changes = array_diff_key($log->changes ?? [], array_flip(['base_salary', 'allowance', 'meal_per_day', 'hourly_cost', 'bank_name', 'bank_number', 'bank_holder', 'ptkp', 'bpjs_health', 'bpjs_jht', 'bpjs_jp'])));
        }

        return $logs;
    }
}
