<?php

namespace App\Filament\Pages\Manufaktur;

use App\Erp\ErpPage;
use App\Models\Employee;
use App\Models\ProductionOperation;
use App\Models\WorkCenter;
use App\Support\Perm;
use Filament\Notifications\Notification;
use Livewire\Attributes\Url;

class LantaiProduksi extends ErpPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-play-circle';

    protected static ?string $slug = 'lantai-produksi';

    public static ?string $module = 'manufaktur';

    public static ?string $cluster_ = 'Produksi';

    public static int $order = 22;

    public static string $label = 'Lantai produksi';

    protected string $view = 'erp.lantai';

    #[Url]
    public ?string $pusat = null;

    public array $isi = [];

    public function mulai(int $id): void
    {
        abort_unless(Perm::can('manufaktur', 'ubah'), 403);
        $op = $this->operasi($id);
        if ($op->productionOrder->status !== 'berjalan') {
            Notification::make()->title('Perintah produksinya belum dimulai.')->danger()->send();

            return;
        }
        $me = Employee::where('user_id', auth()->id())->value('id');
        $op->update(['status' => 'dikerjakan', 'started_at' => now(), 'employee_id' => $op->employee_id ?: $me]);
    }

    public function selesai(int $id): void
    {
        abort_unless(Perm::can('manufaktur', 'ubah'), 403);
        $op = $this->operasi($id);
        $d = $this->isi[$id] ?? [];
        $stop = max(0, (float) ($d['henti'] ?? 0));
        $minutes = ($d['menit'] ?? '') !== '' ? (float) $d['menit'] : max(1, round($op->started_at->diffInSeconds(now()) / 60 - $stop, 1));
        $op->update(['status' => 'selesai', 'finished_at' => now(), 'actual_minutes' => max(0.1, $minutes), 'downtime_minutes' => $stop, 'qty_good' => max(0, (float) ($d['baik'] ?? $op->productionOrder->qty)), 'qty_reject' => max(0, (float) ($d['gagal'] ?? 0))]);
        Notification::make()->title($op->name.' selesai.')->success()->send();
    }

    protected function operasi(int $id): ProductionOperation
    {
        // Baris operasi tidak menyimpan perusahaan, jadi diperiksa lewat perintah induknya.
        return ProductionOperation::with('productionOrder')->whereHas('productionOrder')->findOrFail($id);
    }

    protected function getViewData(): array
    {
        return [
            'pusats' => WorkCenter::where('is_active', true)->orderBy('code')->pluck('name', 'id'),
            'operasi' => ProductionOperation::with('productionOrder.product', 'workCenter', 'employee')->whereIn('status', ['antre', 'dikerjakan'])->whereHas('productionOrder', fn ($q) => $q->whereIn('status', ['direncanakan', 'berjalan']))
                ->when((int) $this->pusat, fn ($q, $id) => $q->where('work_center_id', $id))->orderByRaw("CASE WHEN status = 'dikerjakan' THEN 0 ELSE 1 END")->orderBy('scheduled_date')->orderBy('sequence')->limit(60)->get(),
        ];
    }
}
