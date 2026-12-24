<?php

namespace App\Filament\Pages\Crm;

use App\Erp\ErpPage;
use App\Filament\Resources\Crm\LeadResource;
use App\Models\Lead;
use App\Models\LeadStage;
use App\Support\Perm;
use App\Support\Rp;

class PapanProspek extends ErpPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-view-columns';

    protected static ?string $slug = 'papan-prospek';

    public static ?string $module = 'crm';

    public static ?string $cluster_ = 'Prospek';

    public static int $order = 10;

    public static string $label = 'Papan prospek';

    protected string $view = 'erp.papan';

    public function move(int $id, string $column): void
    {
        abort_unless(Perm::can('crm', 'ubah'), 403);
        $stage = LeadStage::findOrFail((int) $column);
        Lead::findOrFail($id)->update(['lead_stage_id' => $stage->id, 'probability' => $stage->probability, 'closed_at' => $stage->kind === 'terbuka' ? null : now()]);
    }

    protected function getViewData(): array
    {
        $leads = Lead::with('user')->where(fn ($q) => $q->whereNull('closed_at')->orWhere('closed_at', '>=', now()->subDays(30)))->orderByDesc('id')->limit(500)->get()->groupBy('lead_stage_id');
        $r = LeadResource::class;

        return ['baru' => $r::getUrl('create'), 'kolom' => LeadStage::orderBy('position')->get()->map(fn ($s) => [
            'id' => $s->id, 'nama' => $s->name, 'warna' => $s->color, 'info' => Rp::short(($leads[$s->id] ?? collect())->sum('expected_revenue')),
            'kartu' => ($leads[$s->id] ?? collect())->map(fn ($l) => ['id' => $l->id, 'judul' => $l->name, 'sub' => $l->company_name ?: $l->contact_name, 'kiri' => Rp::short($l->expected_revenue), 'kanan' => $l->next_action_at?->format('d/m'), 'telat' => $l->next_action_at && $l->next_action_at < now() && $s->kind === 'terbuka', 'url' => $r::getUrl('view', ['record' => $l])])->all(),
        ])->all()];
    }
}
