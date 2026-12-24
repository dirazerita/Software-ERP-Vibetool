<?php

namespace App\Http\Controllers;

use App\Models\AgentTask;
use App\Models\Attendance;
use App\Models\BaseModel;
use App\Models\ChatMember;
use App\Models\ChatMessage;
use App\Models\ConversationMessage;
use App\Models\CourseEnrollment;
use App\Models\CourseLesson;
use App\Models\DeliveryStop;
use App\Models\Employee;
use App\Models\SignRequest;
use App\Models\StudioRecord;
use App\Models\VendorInvoice;
use App\Services\AgentService;
use App\Services\StudioService;
use App\Support\Perm;
use App\Support\Tenant;
use Illuminate\Support\Facades\Storage;

/** Berkas pribadi: hanya dikirim setelah hak pembukanya diperiksa. */
class BerkasController extends Controller
{
    protected function open(BaseModel $record): void
    {
        abort_unless($record->company && auth()->user()->canAccessTenant($record->company), 404);
        Tenant::set($record->company);
    }

    protected function send(?string $path, ?string $name = null)
    {
        abort_unless($path && Storage::disk('local')->exists($path), 404);
        // Hanya gambar dan PDF yang tampil di browser; lainnya diunduh supaya tidak pernah dijalankan.
        $inline = in_array(Storage::disk('local')->mimeType($path), ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'application/pdf'], true);

        return Storage::disk('local')->response($path, $name ?: basename($path), ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=300'], $inline ? 'inline' : 'attachment');
    }

    public function obrolan(int $id)
    {
        $m = ChatMessage::withoutGlobalScopes()->findOrFail($id);
        $this->open($m);
        abort_unless(ChatMember::where('chat_room_id', $m->chat_room_id)->where('user_id', auth()->id())->exists() && ! $m->removed_at, 404);

        return $this->send($m->file, $m->file_name);
    }

    public function materi(int $id)
    {
        $l = CourseLesson::with(['course' => fn ($q) => $q->withoutGlobalScopes()])->findOrFail($id);
        $this->open($l->course);
        abort_unless(Perm::can('sdm') || CourseEnrollment::where('course_id', $l->course_id)->whereHas('employee', fn ($q) => $q->where('user_id', auth()->id()))->exists(), 403);

        return $this->send($l->file);
    }

    public function absen(int $id, string $kapan)
    {
        $a = Attendance::withoutGlobalScopes()->findOrFail($id);
        $this->open($a);
        abort_unless(Perm::can('sdm') || Employee::where('id', $a->employee_id)->where('user_id', auth()->id())->exists(), 403);

        return $this->send($kapan === 'pulang' ? $a->photo_out : $a->photo_in);
    }

    public function ttd(int $id)
    {
        $r = SignRequest::withoutGlobalScopes()->findOrFail($id);
        $this->open($r);
        abort_unless(Perm::can('dokumen'), 403);

        return $this->send($r->file, str_replace('/', '-', $r->title).'.pdf');
    }

    public function fakturPemasok(int $id)
    {
        $v = VendorInvoice::withoutGlobalScopes()->findOrFail($id);
        $this->open($v);
        abort_unless(Perm::can('pembelian'), 403);

        return $this->send($v->file);
    }

    public function antar(int $id)
    {
        $s = DeliveryStop::with(['deliveryRoute' => fn ($q) => $q->withoutGlobalScopes()])->findOrFail($id);
        $this->open($s->deliveryRoute);
        abort_unless(Perm::can('penjualan'), 403);

        return $this->send($s->photo);
    }

    public function kotakMasuk(int $id)
    {
        $m = ConversationMessage::withoutGlobalScopes()->findOrFail($id);
        $this->open($m);
        abort_unless(Perm::can('crm'), 403);

        return $this->send($m->file, $m->file_name);
    }

    public function agen(int $id, int $ke)
    {
        $t = AgentTask::withoutGlobalScopes()->findOrFail($id);
        $this->open($t);
        abort_unless(AgentService::canSee($t), 403);

        return $this->send($t->files[$ke]['path'] ?? null, $t->files[$ke]['nama'] ?? null);
    }

    public function studio(int $id, string $kolom)
    {
        $r = StudioRecord::withoutGlobalScopes()->findOrFail($id);
        $this->open($r);
        $f = collect($r->studioModule->fields)->whereIn('jenis', ['foto', 'berkas'])->firstWhere('key', $kolom);
        abort_unless($f && StudioService::can($r->studioModule), 403);

        return $this->send($r->data[$kolom] ?? null, str_replace(['/', '\\'], '-', $f['label']).'.'.pathinfo((string) ($r->data[$kolom] ?? ''), PATHINFO_EXTENSION));
    }
}
