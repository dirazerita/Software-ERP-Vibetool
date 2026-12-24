<x-filament-panels::page>
    @if ($terbuka)
        <div class="grid gap-6 xl:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
            <form wire:submit="simpan" class="space-y-4">
                {{ $this->form }}
                <div class="flex flex-wrap gap-2"><button class="erp-tombol utama" wire:loading.attr="disabled" wire:target="simpan">Simpan rancangan</button><button type="button" class="erp-tombol" wire:click="daftar">Kembali ke daftar</button></div>
            </form>
            <aside class="min-w-0"><div class="xl:sticky xl:top-20 space-y-3"><h2 class="font-semibold">Pratinjau formulir</h2><p class="erp-redup erp-kecil">Coba isi di sini. Tidak ada yang tersimpan.</p>{{ $this->pratinjau }}</div></aside>
        </div>
    @else
        <section class="space-y-3"><h2 class="font-semibold">Mulai aplikasi baru</h2>
            <div class="erp-pilihan-kisi">
                <button type="button" class="erp-bidang erp-isi text-left" wire:click="mulai"><b>Dari kosong</b><p class="erp-redup erp-kecil">Susun sendiri kolom dan tahapnya</p></button>
                @foreach ($contoh as $k => $c)<button type="button" class="erp-bidang erp-isi text-left" wire:click="mulai('{{ $k }}')"><b>{{ $c['name'] }}</b><p class="erp-redup erp-kecil">{{ $c['description'] }}</p></button>@endforeach
            </div>
        </section>
        @if ($daftar->isNotEmpty())
            <section class="space-y-3"><h2 class="font-semibold">Aplikasi yang sudah ada</h2>
                <div class="erp-bidang overflow-x-auto"><table class="erp-tabel"><thead><tr><th>Nama</th><th>Keterangan</th><th class="angka">Kolom</th><th class="angka">Data</th><th>Keadaan</th></tr></thead><tbody>
                    @foreach ($daftar as $m)<tr><td><a class="erp-tautan" href="{{ \App\Filament\Pages\Studio\Rancang::getUrl(['a' => $m->id]) }}">{{ $m->name }}</a></td><td>{{ $m->description }}</td><td class="angka">{{ count($m->fields ?? []) }}</td><td class="angka">{{ $m->records_count }}</td><td>{{ $m->is_active ? 'Aktif' : 'Nonaktif' }}</td></tr>@endforeach
                </tbody></table></div>
            </section>
        @endif
    @endif
</x-filament-panels::page>
