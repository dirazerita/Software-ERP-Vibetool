@php
    use App\Support\Rp;
@endphp
<section class="erp-bidang"><div class="erp-kepala"><h2>Slip gaji</h2></div><div class="erp-gulung"><table class="erp-tabel"><thead><tr><th>Karyawan</th><th class="kanan">Bruto</th><th class="kanan">Lembur</th><th class="kanan">BPJS</th><th class="kanan">PPh 21</th><th class="kanan">Pinjaman</th><th class="kanan">Potongan absen</th><th class="kanan">Diterima</th><th></th></tr></thead><tbody>
    @foreach ($r->payslips()->with('employee')->get()->sortBy('employee.name') as $s)<tr><td>{{ $s->employee?->name }}<br><span class="erp-redup erp-kecil">TER {{ $s->ter_category }} {{ Rp::n($s->ter_rate) }}%</span></td>@foreach ([$s->gross, $s->overtime, $s->bpjs_employee, $s->pph21, $s->loan_deduction, $s->absence_deduction] as $v)<td class="kanan">{{ $v ? Rp::n($v) : '' }}</td>@endforeach<td class="kanan"><b>{{ Rp::n($s->net) }}</b></td><td><a href="{{ route('cetak.slip', $s) }}" target="_blank">Slip</a></td></tr>@endforeach
    <tr class="tebal"><td>Jumlah</td><td class="kanan">{{ Rp::n($r->gross) }}</td><td colspan="5"></td><td class="kanan">{{ Rp::n($r->net) }}</td><td></td></tr>
</tbody></table></div></section>
