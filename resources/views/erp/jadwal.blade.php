@php
    use App\Support\Rp;
    use App\Services\ApsService;
    $a = $rencana['angka'];
    $b = $dasar['angka'];
    $dari = now()->startOfDay();
    $sampai = ($a['selesai'] ?? now())->copy()->addDay()->startOfDay();
    $menit = max(1, $dari->diffInMinutes($sampai));
    $posisi = fn ($d) => round(max(0, min(1, $dari->diffInMinutes($d, false) / $menit)) * 100, 3);
    $hari = (int) ceil($menit / 1440);
    $tiap = max(1, (int) ceil($hari / 10));
    $urut = array_values(array_unique(array_column($rencana['tahap'], 'perintah')));
    $warna = fn ($id) => 'var(--erp-seri-'.(array_search($id, $urut) % 6 + 1).')';
@endphp
<x-filament-panels::page>
    <div class="space-y-4">
        <div class="erp-bidang erp-isi flex flex-wrap items-end gap-3">
            <label><span class="erp-label">Cara mengurutkan</span><select class="erp-input" wire:model.live="aturan">@foreach (ApsService::RULES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></label>
            <button type="button" class="erp-tombol utama" wire:click="terapkan" wire:loading.attr="disabled" @disabled($mencoba || ! $rencana['tahap'])>Pakai jadwal ini</button>
            <span class="erp-redup erp-kecil" wire:loading>Menghitung jadwal</span>
        </div>
        @if (! $rencana['tahap'])
            <p class="erp-bidang erp-kosong">Belum ada perintah produksi yang perlu dijadwalkan.</p>
        @else
            <div class="grid gap-4 sm:grid-cols-3">
                <div class="erp-bidang erp-isi"><p class="erp-redup text-sm">Perintah terlambat</p><p class="text-2xl font-semibold {{ $a['telat'] ? 'erp-buruk' : 'erp-baik' }}">{{ $a['telat'] }}</p>@if ($mencoba)<p class="erp-redup erp-kecil">Sebelum dicoba {{ $b['telat'] }}</p>@endif</div>
                <div class="erp-bidang erp-isi"><p class="erp-redup text-sm">Jumlah jam terlambat</p><p class="text-2xl font-semibold">{{ Rp::n($a['jam_telat'], 1) }}</p>@if ($mencoba)<p class="erp-redup erp-kecil">Sebelum dicoba {{ Rp::n($b['jam_telat'], 1) }}</p>@endif</div>
                <div class="erp-bidang erp-isi"><p class="erp-redup text-sm">Semua selesai</p><p class="text-2xl font-semibold">{{ $a['selesai']->format('d/m/Y H:i') }}</p>@if ($mencoba)<p class="erp-redup erp-kecil">Sebelum dicoba {{ $b['selesai']->format('d/m/Y H:i') }}</p>@endif</div>
            </div>
            <section class="erp-bidang">
                <div class="erp-kepala"><h2>Jadwal mesin</h2></div>
                <div class="erp-gulung"><div class="erp-gantt">
                    <div class="baris erp-redup erp-kecil"><div>Pusat kerja</div><div class="lintasan">@for ($i = 0; $i < $hari; $i += $tiap)<span class="absolute top-2" style="left:{{ $posisi($dari->copy()->addDays($i)) }}%">{{ $dari->copy()->addDays($i)->format('d/m') }}</span>@endfor</div></div>
                    @foreach ($a['pakai'] as $wc => $p)
                        @for ($m = 1; $m <= $p['mesin']; $m++)
                            <div class="baris"><div><b class="font-semibold">{{ $p['nama'] }}</b>@if ($p['mesin'] > 1) <span class="erp-redup">{{ $m }}</span>@endif<br><span class="erp-redup erp-kecil">Terpakai {{ $p['persen'] }}%</span></div>
                                <div class="lintasan">@foreach ($rencana['tahap'] as $t)@if ($t['wc'] === $wc && $t['mesin'] === $m)<span class="balok" tabindex="0" title="{{ $t['nomor'] }} {{ $t['produk'] }}, {{ $t['nama'] }}: {{ $t['mulai']->format('d/m H:i') }} - {{ $t['selesai']->format('d/m H:i') }}" style="left:{{ $posisi($t['mulai']) }}%;width:{{ max(.4, $posisi($t['selesai']) - $posisi($t['mulai'])) }}%;background:{{ $warna($t['perintah']) }}"></span>@endif @endforeach<span class="kini" style="left:{{ $posisi(now()) }}%"></span></div></div>
                        @endfor
                    @endforeach
                </div></div>
            </section>
            <section class="erp-bidang">
                <div class="erp-kepala"><h2>Perintah produksi</h2></div>
                <div class="erp-gulung"><table class="erp-tabel"><thead><tr><th>Nomor</th><th>Produk</th><th>Mulai</th><th>Selesai</th><th>Tenggat</th><th>Keadaan</th></tr></thead><tbody>
                    @foreach ($rencana['perintah'] as $o)
                        <tr><td><i class="mr-2 inline-block h-2.5 w-2.5 rounded-sm" style="background:{{ $warna($o['id']) }}"></i><a href="{{ \App\Filament\Resources\Manufaktur\ProductionOrderResource::getUrl('view', ['record' => $o['id']]) }}">{{ $o['nomor'] }}</a></td><td>{{ $o['produk'] }}</td><td>{{ $o['mulai']?->format('d/m H:i') }}</td><td>{{ $o['selesai']->format('d/m H:i') }}</td><td>{{ $o['tenggat']?->format('d/m/Y') }}</td>
                            <td>@if ($o['telat'])<span class="erp-lencana buruk">Telat {{ Rp::n($o['telat'], 1) }} jam</span>@else<span class="erp-lencana baik">Tepat waktu</span>@endif @if ($o['kurang'])<span class="erp-lencana awas" title="{{ implode(', ', $o['kurang']) }}">Bahan kurang</span>@endif</td></tr>
                    @endforeach
                </tbody></table></div>
            </section>
            <section class="erp-bidang">
                <div class="erp-kepala"><h2>Coba perubahan</h2>@if ($mencoba)<button type="button" class="erp-tombol" wire:click="kembalikan">Kembalikan</button>@endif</div>
                <div class="erp-gulung"><table class="erp-tabel"><thead><tr><th>Pusat kerja</th><th>Jam per hari</th><th>Jumlah mesin</th></tr></thead><tbody>
                    @foreach ($pusat as $w)<tr wire:key="w{{ $w->id }}"><td>{{ $w->name }}</td><td><input class="erp-input !w-28" type="number" min="1" max="24" step="0.5" aria-label="Jam per hari {{ $w->name }}" placeholder="{{ $w->hours_per_day }}" wire:model.live.debounce.600ms="coba.{{ $w->id }}.jam"></td><td><input class="erp-input !w-28" type="number" min="1" max="50" aria-label="Jumlah mesin {{ $w->name }}" placeholder="{{ $w->slots }}" wire:model.live.debounce.600ms="coba.{{ $w->id }}.mesin"></td></tr>@endforeach
                </tbody></table></div>
                <p class="erp-isi erp-redup erp-kecil">Percobaan ini tidak mengubah data. Jam kerja tetapnya diatur di Pusat kerja.</p>
            </section>
        @endif
    </div>
</x-filament-panels::page>
