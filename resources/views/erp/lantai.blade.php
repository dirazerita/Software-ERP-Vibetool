<x-filament-panels::page>
    <div class="space-y-3" wire:poll.30s>
        <label class="block max-w-xs"><span class="erp-label">Pusat kerja</span><select class="erp-input" wire:model.live="pusat"><option value="">Semua</option>@foreach ($pusats as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></label>
        <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
            @forelse ($operasi as $o)
                <article class="erp-bidang erp-isi" wire:key="o{{ $o->id }}">
                    <div class="flex items-start justify-between gap-2"><div><h2 class="font-semibold">{{ $o->name }}</h2><p class="erp-redup erp-kecil">{{ $o->productionOrder->number }} · {{ $o->workCenter?->name }}</p></div><span class="erp-lencana {{ $o->status === 'dikerjakan' ? 'baik' : '' }}">{{ $o->status === 'dikerjakan' ? 'Dikerjakan' : 'Antre' }}</span></div>
                    <p class="mt-2 text-sm">{{ $o->productionOrder->product?->name }}, {{ \App\Support\Rp::n($o->productionOrder->qty) }}</p>
                    <p class="erp-redup erp-kecil">Rencana {{ \App\Support\Rp::n($o->planned_minutes, 0) }} menit{{ $o->scheduled_date ? ', '.$o->scheduled_date->format('d/m') : '' }}{{ $o->employee ? ', '.$o->employee->name : '' }}</p>
                    @if ($o->status === 'dikerjakan')
                        <div class="mt-3 grid grid-cols-4 gap-2">
                            @foreach (['baik' => 'Baik', 'gagal' => 'Gagal', 'henti' => 'Henti (mnt)', 'menit' => 'Menit kerja'] as $k => $l)<label><span class="erp-label">{{ $l }}</span><input type="number" min="0" step="any" class="erp-input" wire:model="isi.{{ $o->id }}.{{ $k }}" placeholder="{{ $k === 'baik' ? \App\Support\Rp::n($o->productionOrder->qty) : ($k === 'menit' ? 'otomatis' : 0) }}"></label>@endforeach
                        </div>
                        <button type="button" class="erp-tombol utama mt-3 w-full" wire:click="selesai({{ $o->id }})">Selesai</button>
                    @else
                        <button type="button" class="erp-tombol mt-3 w-full" wire:click="mulai({{ $o->id }})" @disabled($o->productionOrder->status !== 'berjalan')>{{ $o->productionOrder->status === 'berjalan' ? 'Mulai kerjakan' : 'Perintah produksi belum dimulai' }}</button>
                    @endif
                </article>
            @empty
                <div class="erp-bidang erp-kosong md:col-span-2 xl:col-span-3">Tidak ada pekerjaan di antrean. Jadwalkan perintah produksi dulu.</div>
            @endforelse
        </div>
    </div>
</x-filament-panels::page>
