<x-filament-panels::page>
    <div class="space-y-4">
        <section class="erp-bidang erp-isi space-y-2 text-sm">
            <p>Unduh daftar pesanan dari halaman penjual (Tokopedia, Shopee, TikTok Shop, Lazada, Blibli), simpan sebagai CSV, lalu unggah di sini. Pesanan yang sudah pernah masuk dan yang dibatalkan dilewati.</p>
            <p class="erp-redup">Kolom yang harus ada: nomor pesanan, SKU, dan jumlah. Harga, tanggal, pembeli, alamat, ongkir, dan resi ikut dibaca bila ada. SKU harus sama dengan SKU atau kode batang produk di sini.</p>
        </section>
        @if ($hasil)
            <section class="erp-bidang"><div class="erp-kepala"><h2>{{ $hasil['berhasil'] }} masuk, {{ $hasil['lewat'] }} dilewati, {{ count($hasil['gagal']) }} gagal</h2></div>
                @if ($hasil['gagal'])<div class="erp-gulung"><table class="erp-tabel"><thead><tr><th>Pesanan</th><th>Sebab</th></tr></thead><tbody>@foreach ($hasil['gagal'] as $g)<tr><td>{{ $g['nomor'] }}</td><td>{{ $g['sebab'] }}</td></tr>@endforeach</tbody></table></div>@endif
            </section>
        @endif
    </div>
</x-filament-panels::page>
