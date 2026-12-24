<x-filament-panels::page>
    <div class="grid gap-4 xl:grid-cols-[19rem_1fr]">
        <div class="space-y-4">
            <section class="erp-bidang erp-isi space-y-3">
                <label class="block"><span class="erp-label">Sumber data</span><select class="erp-input" wire:model.live="sumber">@foreach ($sumbers as $k => $n)<option value="{{ $k }}">{{ $n }}</option>@endforeach</select></label>
                <label class="block"><span class="erp-label">Kelompokkan per</span><select class="erp-input" wire:model.live="kelompok">@foreach ($s['kelompok'] as $k => $n)<option value="{{ $k }}">{{ $n }}</option>@endforeach</select></label>
                <label class="block"><span class="erp-label">Pecah jadi kolom (opsional)</span><select class="erp-input" wire:model.live="silang"><option value="">Tidak dipecah</option>@foreach ($s['kelompok'] as $k => $n)<option value="{{ $k }}">{{ $n }}</option>@endforeach</select></label>
                <div class="grid grid-cols-2 gap-2">
                    <label><span class="erp-label">Ukuran</span><select class="erp-input" wire:model.live="ukuran">@foreach ($s['ukuran'] as $k => $n)<option value="{{ $k }}">{{ $n }}</option>@endforeach</select></label>
                    <label><span class="erp-label">Hitungan</span><select class="erp-input" wire:model.live="hitungan">@foreach (['sum' => 'Jumlah', 'avg' => 'Rata-rata', 'count' => 'Banyak', 'max' => 'Terbesar', 'min' => 'Terkecil'] as $k => $n)<option value="{{ $k }}">{{ $n }}</option>@endforeach</select></label>
                    <label><span class="erp-label">Dari</span><input type="date" class="erp-input" wire:model.live.debounce.600ms="dari"></label>
                    <label><span class="erp-label">Sampai</span><input type="date" class="erp-input" wire:model.live.debounce.600ms="sampai"></label>
                </div>
                <label class="block"><span class="erp-label">Tampilkan grafik</span><select class="erp-input" wire:model.live="grafik"><option value="batang">Ya</option><option value="tabel">Tabel saja</option></select></label>
                <hr class="border-[var(--erp-garis)]">
                <label class="block"><span class="erp-label">Nama laporan</span><input class="erp-input" wire:model="nama" maxlength="100"></label>
                @error('nama')<p class="erp-buruk erp-kecil">{{ $message }}</p>@enderror
                <div class="flex gap-2"><button type="button" class="erp-tombol utama flex-1" wire:click="simpan">Simpan</button><button type="button" class="erp-tombol" wire:click="unduh">Excel</button></div>
            </section>
            <section class="erp-bidang"><div class="erp-kepala"><h2>Laporan tersimpan</h2></div>
                @forelse ($tersimpan as $r)<div class="flex items-center justify-between gap-2 border-b border-[var(--erp-garis)] px-4 py-2 text-sm last:border-0"><button type="button" class="erp-tautan text-left" wire:click="muat({{ $r->id }})">{{ $r->name }}</button><button type="button" class="erp-buruk erp-kecil" wire:click="hapus({{ $r->id }})" wire:confirm="Hapus laporan ini?">Hapus</button></div>
                @empty<p class="erp-kosong">Belum ada laporan tersimpan.</p>@endforelse
            </section>
        </div>
        <section class="erp-bidang self-start" wire:loading.class="opacity-60">
            <div class="erp-kepala"><h2>{{ $hasil['judul'] }}</h2></div>
            @if ($grafik === 'batang' && $hasil['grafik'])<div class="erp-isi border-b border-[var(--erp-garis)]">@include('bagian.grafik', ['g' => $hasil['grafik'], 'judul' => $hasil['judul']])</div>@endif
            @include('bagian.tabel', ['t' => $hasil])
        </section>
    </div>
</x-filament-panels::page>
