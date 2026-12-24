<x-filament-panels::page>
    <div class="space-y-4">
        @if ($setuju)
            <a href="{{ \App\Filament\Pages\Persetujuan::getUrl() }}" class="erp-bidang erp-fokus flex items-center justify-between gap-3 px-4 py-3" style="border-color:var(--erp-awas)">
                <span class="font-semibold">{{ $setuju }} permintaan menunggu persetujuan Anda</span><span class="erp-tautan">Buka</span>
            </a>
        @endif

        <nav class="erp-modul" aria-label="Modul">
            @foreach ($modul as $m)
                <a href="{{ $m['url'] }}" class="erp-fokus" style="--warna:{{ $m[2] }}"><i>@svg($m[1])</i><span><strong>{{ $m[0] }}</strong><span>{{ $m[4] }}</span></span></a>
            @endforeach
            <a href="{{ \App\Filament\Pages\Sdm\RuangSaya::getUrl() }}" class="erp-fokus" style="--warna:#0f766e"><i>@svg('heroicon-o-user-circle')</i><span><strong>Ruang saya</strong><span>Absen, cuti, slip gaji</span></span></a>
        </nav>

        @if ($angka)
            <section class="erp-bidang erp-angka overflow-hidden" aria-label="Angka utama">
                @foreach ($angka as [$l, $v, $k, $u])
                    <a href="{{ $u }}" class="erp-fokus hover:bg-[var(--erp-dasar)]"><small>{{ $l }}</small><b>{{ $v }}</b><small>{{ $k }}</small></a>
                @endforeach
            </section>
        @endif

        <div class="grid gap-4 xl:grid-cols-5">
            @if ($grafik)
                <section class="erp-bidang xl:col-span-3">
                    <div class="erp-kepala"><h2>Penjualan dan pembelian 12 bulan</h2><span class="erp-redup erp-kecil">Tanpa pajak</span></div>
                    <div class="erp-isi">@include('bagian.grafik', ['g' => $grafik, 'judul' => 'Penjualan dan pembelian 12 bulan'])</div>
                </section>
            @endif
            <section class="erp-bidang xl:col-span-2">
                <div class="erp-kepala"><h2>Perlu diperhatikan</h2></div>
                @forelse ($pengingat as $p)
                    <a href="{{ $p['url'] }}" class="erp-fokus flex items-center justify-between gap-3 border-b border-[var(--erp-garis)] px-4 py-2.5 text-sm last:border-0 hover:bg-[var(--erp-dasar)]"><span>{{ $p['teks'] }}</span><span class="erp-lencana {{ $p['nada'] }}">{{ $p['kapan'] }}</span></a>
                @empty
                    <p class="erp-kosong">Tidak ada tagihan, kontrak, atau surat yang lewat waktu.</p>
                @endforelse
            </section>
        </div>

        <div class="grid gap-4 xl:grid-cols-2">
            <section class="erp-bidang">
                <div class="erp-kepala"><h2>Aktivitas saya minggu ini</h2></div>
                @forelse ($aktivitas as $a)
                    <div class="flex items-center gap-3 border-b border-[var(--erp-garis)] px-4 py-2.5 text-sm last:border-0">
                        <button type="button" class="erp-tombol !min-h-8 !px-2" wire:click="selesai({{ $a->id }})" aria-label="Tandai selesai: {{ $a->title }}">@svg('heroicon-m-check', 'h-4 w-4')</button>
                        <span class="flex-1">{{ $a->title }}<br><span class="erp-redup erp-kecil">{{ $a->subject?->label() }}</span></span>
                        <span class="erp-lencana {{ $a->due_at < now() ? 'buruk' : '' }}">{{ $a->due_at->format('d/m H:i') }}</span>
                    </div>
                @empty
                    <p class="erp-kosong">Tidak ada aktivitas yang harus dikerjakan.</p>
                @endforelse
            </section>
            <section class="erp-bidang">
                <div class="erp-kepala"><h2>Pengumuman</h2></div>
                @forelse ($umum as $u)
                    <article class="border-b border-[var(--erp-garis)] px-4 py-3 text-sm last:border-0"><h3 class="font-semibold">{{ $u->title }}</h3><p class="mt-1 whitespace-pre-line">{{ $u->body }}</p><p class="erp-redup erp-kecil mt-1">{{ $u->published_at->format('d/m/Y') }}</p></article>
                @empty
                    <p class="erp-kosong">Belum ada pengumuman.</p>
                @endforelse
            </section>
        </div>
    </div>
</x-filament-panels::page>
