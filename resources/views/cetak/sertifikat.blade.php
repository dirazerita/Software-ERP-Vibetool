<!doctype html>
<html lang="id"><head><meta charset="utf-8"><title>Sertifikat</title><style>
@page { margin: 0; }
body { font-family: 'DejaVu Sans', sans-serif; color: #1c1917; margin: 34px; }
.bingkai { border: 3px solid #0f766e; padding: 52px 60px; height: 590px; text-align: center; }
h1 { font-size: 34px; letter-spacing: 3px; color: #0f766e; margin: 26px 0 4px; }
h2 { font-size: 27px; margin: 22px 0 6px; }
p { font-size: 13px; margin: 6px 0; }
.redup { color: #6f6862; font-size: 10px; }
a { color: #0f766e; }
</style></head><body><div class="bingkai">
<b style="font-size:16px">{{ $c->legal_name ?: $c->name }}</b>
<h1>SERTIFIKAT</h1><p>Nomor {{ $e->certificate_no }}</p>
<p style="margin-top:34px">Diberikan kepada</p><h2>{{ $e->employee->name }}</h2>
<p>yang telah menyelesaikan kursus</p><p style="font-size:19px;font-weight:bold">{{ $e->course->name }}</p>
<p>dengan nilai {{ $e->score }}, pada {{ $e->passed_at->translatedFormat('j F Y') }}</p>
<p class="redup" style="margin-top:74px">Periksa keasliannya di {{ route('sertifikat', $e->token) }}</p>
<p class="redup">{{ config('erp.brand.before') }}<a href="{{ config('erp.brand.url') }}">{{ config('erp.brand.link_text') }}</a></p>
</div></body></html>
