<x-filament-panels::page>
    <div class="space-y-4">
        <label class="block max-w-sm"><span class="erp-label">Proyek</span><select class="erp-input" wire:model.live="proyek">@foreach ($proyeks as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></label>
        @if (! $p || $tugas->isEmpty())
            <div class="erp-bidang erp-kosong">{{ $p ? 'Tugas proyek ini belum punya tenggat. Isi tanggal mulai dan tenggat di daftar tugas.' : 'Pilih proyek.' }}</div>
        @else
            @php
                $hari = max(1, $dari->diffInDays($sampai));
                $posisi = fn ($d) => round(max(0, min(1, $dari->diffInDays($d, false) / $hari)) * 100, 3);
                $minggu = max(1, (int) ceil($hari / 7 / 12));
            @endphp
            <section class="erp-bidang">
                <div class="erp-kepala"><h2>{{ $p->name }}</h2><span class="erp-lencana baik">{{ \App\Support\Rp::n($p->progress, 1) }}% selesai</span></div>
                <div class="erp-gulung"><div class="erp-gantt">
                    <div class="baris erp-redup erp-kecil"><div>Tugas</div><div class="lintasan">@for ($d = $dari->copy(); $d < $sampai; $d->addWeeks($minggu))<span class="absolute top-2" style="left:{{ $posisi($d) }}%">{{ $d->format('d/m') }}</span>@endfor</div></div>
                    @foreach ($tugas as $t)
                        @php($a = $posisi($t->starts_at ?? $t->due_date)) @php($b = $posisi($t->due_date->copy()->addDay()))
                        <div class="baris"><div><b class="font-semibold">{{ $t->title }}</b><br><span class="erp-redup erp-kecil">{{ $t->employee?->name ?? 'Belum ada pelaksana' }}</span></div>
                            <div class="lintasan" title="{{ $t->title }}: {{ ($t->starts_at ?? $t->due_date)->format('d/m/Y') }} s/d {{ $t->due_date->format('d/m/Y') }}, {{ $t->progress }}%"><span class="balok" style="left:{{ $a }}%;width:{{ max(.5, $b - $a) }}%"><i style="width:{{ $t->done_at ? 100 : $t->progress }}%"></i></span>@if (now() >= $dari && now() <= $sampai)<span class="kini" style="left:{{ $posisi(now()) }}%"></span>@endif</div></div>
                    @endforeach
                </div></div>
            </section>
            @if ($kurva)
                <section class="erp-bidang"><div class="erp-kepala"><h2>Kurva S (bobot kumulatif, %)</h2></div><div class="erp-isi">@include('bagian.grafik', ['judul' => 'Kurva S', 'g' => ['jenis' => 'garis', 'uang' => false, 'label' => array_column($kurva, 'label'), 'seri' => ['Rencana' => array_column($kurva, 'rencana'), 'Realisasi' => array_column($kurva, 'realisasi')]]])</div></section>
            @endif
        @endif
    </div>
</x-filament-panels::page>
