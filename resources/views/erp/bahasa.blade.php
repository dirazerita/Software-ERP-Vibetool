<x-filament-panels::page>
    <section class="space-y-3"><h2 class="font-semibold">Bahasa layar Anda</h2>
        <div class="flex flex-wrap gap-2">@foreach ($pilihan as $k => $n)<a class="erp-tombol {{ app()->getLocale() === $k ? 'utama' : '' }}" href="{{ route('bahasa', $k) }}">{{ $n }}</a>@endforeach</div>
        <p class="erp-redup erp-kecil">Hanya mengubah layar Anda. Dokumen untuk pelanggan tetap berbahasa Indonesia.</p></section>
    @if ($boleh)
        <section class="erp-bidang erp-isi space-y-3"><h2 class="font-semibold">Tambah bahasa sendiri</h2>
            <p>Unduh daftar teksnya, isi kolom Terjemahan di Excel atau Google Sheets, lalu unggah lagi sebagai CSV. Tidak harus selesai sekaligus.</p>
            <button type="button" class="erp-tombol" wire:click="unduh">Unduh daftar teks</button>
            @if ($sendiri)<div class="overflow-x-auto"><table class="erp-tabel"><thead><tr><th>Bahasa</th><th>Kode</th><th class="angka">Sudah diterjemahkan</th><th></th></tr></thead><tbody>@foreach ($sendiri as $k => $b)<tr><td>{{ $b['nama'] }}</td><td>{{ $k }}</td><td class="angka">{{ $b['terisi'] }}/{{ $total }}</td><td class="kanan"><button type="button" class="erp-tautan" wire:click="unduh('{{ $k }}')">Unduh</button> <button type="button" class="erp-buruk" wire:click="hapus('{{ $k }}')" wire:confirm="Hapus bahasa ini? Pengguna yang memakainya kembali ke bahasa Indonesia.">Hapus</button></td></tr>@endforeach</tbody></table></div>@endif
        </section>
    @endif
</x-filament-panels::page>
