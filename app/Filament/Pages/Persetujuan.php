<?php

namespace App\Filament\Pages;

use App\Erp\Act;
use App\Erp\DocumentResource;
use App\Models\Approval;
use App\Models\Document;
use App\Models\ExpenseClaim;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\Payment;
use App\Services\ApprovalService;
use App\Services\DocumentService;
use App\Support\Rp;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Model;

class Persetujuan extends Page
{
    protected static ?string $slug = 'persetujuan';

    protected static ?string $title = 'Persetujuan';

    protected string $view = 'erp.persetujuan';

    public static ?string $module = null;

    public array $catatan = [];

    public function putuskan(int $id, bool $yes): void
    {
        $approval = Approval::findOrFail($id);
        Act::try(fn () => ApprovalService::decide($approval, $yes, mb_substr($this->catatan[$id] ?? '', 0, 500) ?: null)) && Notification::make()->title($yes ? 'Disetujui.' : 'Ditolak.')->success()->send();
        unset($this->catatan[$id]);
    }

    /** @return array{jenis: string, judul: string, ket: string, nilai: ?string, url: ?string} */
    public static function describe(Model $m): array
    {
        return match (true) {
            $m instanceof Document => ['jenis' => DocumentService::label($m->type), 'judul' => $m->number, 'ket' => (string) $m->partner?->name, 'nilai' => Rp::f($m->total, $m->currency), 'url' => DocumentResource::for($m->type)::canViewAny() ? DocumentResource::link($m) : null],
            $m instanceof Payment => ['jenis' => $m->type === 'terima' ? 'Penerimaan uang' : 'Pembayaran', 'judul' => $m->number, 'ket' => (string) $m->partner?->name, 'nilai' => Rp::f($m->amount, $m->currency), 'url' => null],
            $m instanceof LeaveRequest => ['jenis' => 'Cuti', 'judul' => (string) $m->employee?->name, 'ket' => $m->leaveType?->name.', '.$m->starts_at->format('d/m/Y').' s/d '.$m->ends_at->format('d/m/Y').'. '.$m->reason, 'nilai' => $m->days.' hari', 'url' => null],
            $m instanceof OvertimeRequest => ['jenis' => 'Lembur', 'judul' => (string) $m->employee?->name, 'ket' => $m->date->format('d/m/Y').'. '.$m->reason, 'nilai' => Rp::n($m->hours).' jam', 'url' => null],
            $m instanceof ExpenseClaim => ['jenis' => 'Klaim biaya', 'judul' => $m->number.' '.$m->employee?->name, 'ket' => (string) $m->description, 'nilai' => Rp::f($m->total), 'url' => null],
            default => ['jenis' => 'Data', 'judul' => method_exists($m, 'label') ? $m->label() : '#'.$m->getKey(), 'ket' => '', 'nilai' => null, 'url' => null],
        };
    }

    protected function getViewData(): array
    {
        return [
            'tunggu' => Approval::with('approvable')->where('status', 'menunggu')->orderBy('id')->limit(300)->get()->filter(fn ($a) => $a->approvable && ApprovalService::canDecide($a)),
            'riwayat' => Approval::with('approvable')->where('decided_by', auth()->id())->latest('decided_at')->limit(15)->get()->filter(fn ($a) => $a->approvable),
        ];
    }
}
