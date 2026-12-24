<div class="erp-gulung"><table class="erp-tabel"><thead><tr><th>Tanggal</th><th>Kejadian</th><th>Dokumen</th><th>Pihak</th><th>Gudang</th><th class="kanan">Jumlah</th></tr></thead><tbody>
    @forelse ($moves as $m)<tr><td>{{ $m->date->format('d/m/Y') }}</td><td>{{ ucfirst(str_replace('_', ' ', $m->kind)) }}</td><td>{{ $m->source?->label() ?? $m->description }}</td><td>{{ $m->source instanceof \App\Models\Document ? $m->source->partner?->name : '' }}</td><td>{{ $m->warehouse?->name }}</td><td class="kanan {{ $m->qty < 0 ? 'erp-buruk' : '' }}">{{ \App\Support\Rp::n($m->qty, 4) }}</td></tr>
    @empty<tr><td colspan="6"><p class="erp-kosong">Lot ini belum pernah bergerak.</p></td></tr>@endforelse
</tbody></table></div>
