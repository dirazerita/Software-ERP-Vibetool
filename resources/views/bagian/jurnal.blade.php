@foreach ($journals as $j)
    <div class="border-t border-[var(--erp-garis)] px-4 py-2 text-sm first:border-0"><b>{{ $j->number }}</b> <span class="erp-redup">{{ $j->date->format('d/m/Y') }}, {{ $j->description }}</span></div>
    <div class="erp-gulung"><table class="erp-tabel"><thead><tr><th>Akun</th><th>Keterangan</th><th class="kanan">Debit</th><th class="kanan">Kredit</th></tr></thead><tbody>
        @foreach ($j->lines as $l)<tr><td>{{ $l->account?->code }} {{ $l->account?->name }}</td><td>{{ $l->description }}</td><td class="kanan">{{ $l->debit ? \App\Support\Rp::n($l->debit) : '' }}</td><td class="kanan">{{ $l->credit ? \App\Support\Rp::n($l->credit) : '' }}</td></tr>@endforeach
        <tr class="tebal"><td colspan="2">Jumlah</td><td class="kanan">{{ \App\Support\Rp::n($j->lines->sum('debit')) }}</td><td class="kanan">{{ \App\Support\Rp::n($j->lines->sum('credit')) }}</td></tr>
    </tbody></table></div>
@endforeach
