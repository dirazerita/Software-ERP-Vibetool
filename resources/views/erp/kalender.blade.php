<x-filament-panels::page>
    <section class="erp-bidang">
        <div class="erp-kepala"><h2>{{ $awal->translatedFormat('F Y') }}</h2><div class="flex gap-1.5"><button type="button" class="erp-tombol" wire:click="geser(-1)" aria-label="Bulan sebelumnya">@svg('heroicon-m-chevron-left', 'h-4 w-4')</button><button type="button" class="erp-tombol" wire:click="geser(1)" aria-label="Bulan berikutnya">@svg('heroicon-m-chevron-right', 'h-4 w-4')</button></div></div>
        <div class="erp-gulung"><div class="erp-kalender">
            @foreach (['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'] as $h)<div class="hari">{{ $h }}</div>@endforeach
            @for ($d = $dari->copy(); $d <= $sampai; $d->addDay())
                <div class="{{ $d->month !== $awal->month ? 'luar' : '' }}"><span class="{{ $d->isToday() ? 'erp-lencana baik' : '' }}">{{ $d->day }}</span>
                    @foreach ($acara[$d->format('Y-m-d')] ?? [] as $a)<span class="acara" title="{{ $a['jam'] }} {{ $a['judul'] }}" @if ($a['selesai']) style="text-decoration:line-through;opacity:.6" @endif><b>{{ $a['jam'] }}</b> {{ $a['judul'] }}</span>@endforeach
                </div>
            @endfor
        </div></div>
    </section>
</x-filament-panels::page>
