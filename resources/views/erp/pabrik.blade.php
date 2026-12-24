@php
    use App\Support\Rp;
    use App\Services\IotService;
    $sembunyi = ['status', 'henti_sejak', 'hitung', 'hitung_hari', 'tanggal', 'stabil', 'satuan'];
@endphp
<x-filament-panels::page>
    <div class="space-y-4" wire:poll.10s>
        @if ($peringatan->isNotEmpty())
            <section class="erp-bidang"><div class="erp-kepala"><h2>Perlu dilihat</h2><a class="erp-tautan erp-kecil" href="{{ \App\Filament\Resources\Manufaktur\IotAlertResource::getUrl() }}">Semua peringatan</a></div><ul class="erp-isi space-y-1 text-sm">@foreach ($peringatan as $p)<li><span class="erp-lencana buruk">{{ $p->created_at->format('H:i') }}</span> {{ $p->message }}</li>@endforeach</ul></section>
        @endif
        <div class="grid gap-4 lg:grid-cols-2">
            @foreach ($pusat as $p)
                @php($jalan = $p['alat']->contains(fn ($d) => $d->online() && ($d->state['status'] ?? '') === 'jalan')) @php($henti = $p['alat']->first(fn ($d) => $d->online() && ($d->state['status'] ?? '') === 'henti'))
                <section class="erp-bidang" wire:key="p{{ $p['w']->id }}">
                    <div class="erp-kepala"><h2>{{ $p['w']->name }}</h2><span class="erp-lencana {{ $henti ? 'buruk' : ($jalan ? 'baik' : '') }}">{{ $henti ? 'Berhenti' : ($jalan ? 'Berjalan' : 'Tidak ada kabar') }}</span></div>
                    <div class="erp-isi space-y-3 text-sm">
                        @forelse ($p['kerja'] as $op)
                            @php($persen = $op->productionOrder->qty > 0 ? min(100, round($op->qty_good / $op->productionOrder->qty * 100)) : 0)
                            <div><div class="flex justify-between gap-2"><span><b class="font-semibold">{{ $op->productionOrder->number }}</b> {{ $op->productionOrder->product?->name }}, {{ $op->name }}</span><span>{{ Rp::n($op->qty_good) }} / {{ Rp::n($op->productionOrder->qty) }}</span></div><div class="mt-1 h-2 overflow-hidden rounded-full bg-[var(--erp-garis)]" role="progressbar" aria-valuenow="{{ $persen }}" aria-label="Hasil {{ $op->productionOrder->number }}"><i class="block h-full bg-[var(--erp-utama)]" style="width:{{ $persen }}%"></i></div></div>
                        @empty<p class="erp-redup">Tidak ada pekerjaan yang sedang dikerjakan.</p>@endforelse
                        @foreach ($p['alat'] as $d)@include('erp.bagian-alat', ['d' => $d])@endforeach
                    </div>
                </section>
            @endforeach
            @if ($lain->isNotEmpty())
                <section class="erp-bidang"><div class="erp-kepala"><h2>Sensor lain</h2></div><div class="erp-isi space-y-3 text-sm">@foreach ($lain as $d)@include('erp.bagian-alat', ['d' => $d])@endforeach</div></section>
            @endif
        </div>
    </div>
</x-filament-panels::page>
