@php($d = $r)
@if (\App\Support\Perm::can('manufaktur', 'ubah'))
<section class="erp-bidang"><div class="erp-kepala"><h2>Cara menyambungkan</h2></div><div class="erp-isi space-y-3 text-sm">
    <p>Alat mengirim data ke alamat ini dengan kuncinya sendiri. Simpan kunci ini seperti kata sandi.</p>
    <p><span class="erp-label">Alamat</span><code class="break-all">{{ url('/api/alat') }}</code></p>
    <p><span class="erp-label">Kunci alat</span><code class="break-all">{{ $d->token }}</code></p>
    <pre class="erp-gulung rounded bg-[var(--erp-dasar)] p-3 text-xs">curl -X POST {{ url('/api/alat') }} -H "Authorization: Bearer {{ $d->token }}" -H "Content-Type: application/json" -d '{!! ['rfid' => '{"epc":["E28011700000020F6A8B1C2D"]}', 'timbangan' => '{"baris":"ST,GS,+0012.40kg"}'][$d->kind] ?? '{"data":{"status":"jalan","suhu":71.5,"hitung":1}}' !!}'</pre>
</div></section>
@endif
@if ($d->state)<section class="erp-bidang"><div class="erp-kepala"><h2>Kabar terakhir</h2><span class="erp-lencana {{ $d->online() ? 'baik' : '' }}">{{ $d->online() ? 'Tersambung' : 'Tidak tersambung' }}</span></div><div class="erp-isi text-sm">@include('erp.bagian-alat', ['d' => $d, 'sembunyi' => ['henti_sejak', 'hitung', 'hitung_hari', 'tanggal', 'stabil', 'satuan']])</div></section>@endif
