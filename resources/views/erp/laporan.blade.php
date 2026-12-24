<x-filament-panels::page>
    <div class="space-y-4">
        @if (array_intersect($pakai, ['tanggal', 'sampai', 'dimensi']) || $opsi)
            <div class="erp-bidang erp-isi erp-tanpa-cetak flex flex-wrap items-end gap-3">
                @if (in_array('tanggal', $pakai))
                    <label><span class="erp-label">Dari</span><input type="date" class="erp-input" wire:model.live.debounce.600ms="dari"></label>
                @endif
                @if (array_intersect($pakai, ['tanggal', 'sampai']))
                    <label><span class="erp-label">{{ in_array('tanggal', $pakai) ? 'Sampai' : 'Per tanggal' }}</span><input type="date" class="erp-input" wire:model.live.debounce.600ms="sampai"></label>
                @endif
                @if ($opsi)
                    <label><span class="erp-label">{{ $this->choiceLabel() }}</span><select class="erp-input" wire:model.live="pilihan">@foreach ($opsi as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></label>
                @endif
                @foreach ([['cabang', 'Cabang', $cabangs], ['pusat', 'Pusat biaya', $pusats], ['proyek', 'Proyek', $proyeks]] as [$k, $l, $o])
                    @if (in_array('dimensi', $pakai) && count($o))
                        <label><span class="erp-label">{{ $l }}</span><select class="erp-input" wire:model.live="{{ $k }}"><option value="">Semua</option>@foreach ($o as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></label>
                    @endif
                @endforeach
                @if ($bukus)<label><span class="erp-label">Standar akuntansi</span><select class="erp-input" wire:model.live="buku"><option value="">Buku utama</option>@foreach ($bukus as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></label>@endif
                @if (in_array('tanggal', $pakai))
                    <div class="flex flex-wrap gap-1.5">@foreach (['bulan' => 'Bulan ini', 'bulan_lalu' => 'Bulan lalu', 'kuartal' => 'Kuartal ini', 'tahun' => 'Tahun ini', 'tahun_lalu' => 'Tahun lalu'] as $k => $n)<button type="button" class="erp-tombol" wire:click="preset('{{ $k }}')">{{ $n }}</button>@endforeach</div>
                @endif
            </div>
        @endif
        @if ($catatan)<p class="erp-redup text-sm">{{ $catatan }}</p>@endif
        <div class="space-y-4" wire:loading.class="opacity-60">
            @forelse ($tabel as $t)
                <section class="erp-bidang">
                    <div class="erp-kepala"><h2>{{ $t['judul'] }}</h2><span class="erp-redup erp-kecil">{{ $this->period() }}</span></div>
                    @if (! empty($t['grafik']))<div class="erp-isi border-b border-[var(--erp-garis)]">@if (! empty($t['grafik']['judul']))<p class="mb-2 text-sm font-semibold">{{ $t['grafik']['judul'] }}</p>@endif @include('bagian.grafik', ['g' => $t['grafik'], 'judul' => $t['judul']])</div>@endif
                    @include('bagian.tabel', ['t' => $t])
                </section>
            @empty
                <div class="erp-bidang erp-kosong">Belum ada yang bisa ditampilkan.</div>
            @endforelse
        </div>
    </div>
</x-filament-panels::page>
