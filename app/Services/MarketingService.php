<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\Campaign;
use App\Models\Document;
use App\Models\Lead;
use App\Models\Partner;
use Illuminate\Support\Collection;

class MarketingService
{
    /** @return Collection<int, array{nama: string, tujuan: string}> */
    public static function recipients(Campaign $c): Collection
    {
        $column = $c->channel === 'email' ? 'email' : 'whatsapp';
        if ($c->segment === 'prospek') {
            return Lead::whereHas('leadStage', fn ($q) => $q->where('kind', 'terbuka'))->get()->map(fn ($l) => ['nama' => $l->contact_name ?: $l->name, 'tujuan' => $c->channel === 'email' ? $l->email : $l->phone])->filter(fn ($r) => filled($r['tujuan']))->unique('tujuan')->values();
        }

        return Partner::where('is_customer', true)->where('is_blocked', false)->whereNotNull($column)->where($column, '!=', '')
            ->when($c->segment === 'grup', fn ($q) => $q->where('group', $c->segment_group))
            ->when($c->segment === 'tidur', fn ($q) => $q->whereNotIn('id', Document::where('type', 'faktur_jual')->where('date', '>=', now()->subDays(90)->format('Y-m-d'))->whereNotNull('partner_id')->select('partner_id')))
            ->get()->map(fn ($p) => ['nama' => $p->contact_person ?: $p->name, 'tujuan' => $p->{$column}])->unique('tujuan')->values();
    }

    public static function send(Campaign $c): int
    {
        if ($c->status !== 'draft') {
            throw new BizException('Kampanye ini sudah dikirim.');
        }
        $people = static::recipients($c);
        if ($people->isEmpty()) {
            throw new BizException('Tidak ada penerima di segmen ini.');
        }
        foreach ($people as $p) {
            AutomationService::queue($c->channel, $p['tujuan'], $c->subject ?: $c->name, str_replace('{nama}', $p['nama'], $c->message), null, $c->id);
        }
        $c->update(['status' => 'terkirim', 'sent_at' => now(), 'recipients' => $people->count()]);

        return $people->count();
    }
}
