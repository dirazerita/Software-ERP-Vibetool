@php
    use App\Support\Rp;
    $isi = $r->items()->orderBy('id')->get();
    $masalah = $r->status === 'draft' ? \App\Services\PaymentBatchService::problems($r) : [];
    $jenis = ['faktur' => 'Tagihan', 'gaji' => 'Gaji', 'klaim' => 'Klaim', 'lain' => 'Lainnya'];
@endphp
<section class="erp-bidang"><div class="erp-kepala"><h2>Tujuan pembayaran</h2><span class="font-semibold">{{ Rp::f($isi->sum('amount')) }}</span></div>
    @if ($masalah)<ul class="erp-isi erp-buruk space-y-1 text-sm">@foreach ($masalah as $m)<li>{{ $m }}</li>@endforeach</ul>@endif
    @if ($isi->isEmpty())<p class="erp-kosong">Belum ada tujuan. Tambahkan tagihan, gaji, atau klaim lewat tombol di atas.</p>@else
    <div class="erp-gulung"><table class="erp-tabel"><thead><tr><th>Tujuan</th><th>Jenis</th><th>Rekening</th><th>Berita</th><th class="kanan">Jumlah</th><th>Status</th></tr></thead><tbody>
        @foreach ($isi as $i)<tr><td>{{ $i->name }}</td><td>{{ $jenis[$i->kind] ?? $i->kind }}</td><td>{{ \App\Services\BankSnapService::CODES[$i->bank_code] ?? $i->bank_code }} {{ $i->bank_number }}<br><span class="erp-redup">{{ $i->bank_holder }}</span>@if ($i->checked_name)<br><span class="{{ \App\Services\PaymentBatchService::similar($i->checked_name, (string) $i->bank_holder) ? 'erp-baik' : 'erp-buruk' }}">Di bank: {{ $i->checked_name }}</span>@endif</td><td>{{ $i->remark }}</td><td class="kanan">{{ Rp::n($i->amount) }}</td><td><span class="erp-lencana {{ ['berhasil' => 'baik', 'gagal' => 'buruk', 'periksa' => 'awas', 'dikirim' => 'awas'][$i->status] ?? '' }}">{{ \App\Services\PaymentBatchService::ITEM[$i->status] }}</span>@if ($i->message)<br><span class="erp-redup">{{ $i->message }}</span>@endif @if ($i->bank_reference)<br><span class="erp-redup">{{ $i->bank_reference }}</span>@endif</td></tr>@endforeach
    </tbody></table></div>@endif
</section>
