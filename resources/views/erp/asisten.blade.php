<x-filament-panels::page>
    <section class="erp-bidang mx-auto w-full max-w-3xl">
        @if (! $siap)
            <p class="erp-kosong">Asisten belum aktif. Isi kunci API milik Anda di <a class="erp-tautan" href="{{ \App\Filament\Pages\Pengaturan\PengaturanPerusahaan::getUrl(['tab' => 'integrasi']) }}">Pengaturan perusahaan</a>. Tanpa kunci, tidak ada data yang keluar dari server ini.</p>
        @else
            <div class="erp-isi space-y-3" aria-live="polite">
                @forelse ($obrolan as $o)
                    <div class="{{ $o['dari'] === 'saya' ? 'ml-10 rounded-xl bg-[var(--erp-utama-lembut)] p-3' : 'mr-4' }} text-sm {{ $o['dari'] === 'galat' ? 'erp-buruk' : '' }}"><div class="whitespace-pre-line">{{ $o['teks'] }}</div></div>
                @empty
                    <p class="text-sm">Tanyakan angka perusahaan, misalnya:</p>
                    <div class="flex flex-wrap gap-2">@foreach (['Produk apa yang paling menguntungkan tahun ini?', 'Siapa pelanggan yang tagihannya paling lama?', 'Barang apa yang harus segera dipesan?'] as $q)<button type="button" class="erp-tombol" wire:click="contoh('{{ $q }}')">{{ $q }}</button>@endforeach</div>
                @endforelse
                <p wire:loading wire:target="kirim,contoh" class="erp-redup text-sm">Sedang membaca data...</p>
            </div>
            <form wire:submit="kirim" class="flex gap-2 border-t border-[var(--erp-garis)] p-3"><input class="erp-input" wire:model="tanya" maxlength="1000" placeholder="Tulis pertanyaan" aria-label="Pertanyaan"><button class="erp-tombol utama" wire:loading.attr="disabled">Kirim</button></form>
        @endif
    </section>
    <p class="erp-redup erp-kecil text-center">Jawaban bisa keliru. Periksa angkanya di laporan sebelum dipakai untuk keputusan.</p>
</x-filament-panels::page>
