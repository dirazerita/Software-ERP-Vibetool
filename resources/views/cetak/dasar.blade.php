<!doctype html>
<html lang="id"><head><meta charset="utf-8"><title>@yield('judul')</title>
<style>
@page { margin: 28px 34px 46px; }
body { font-family: 'DejaVu Sans', sans-serif; font-size: 9.5px; color: #1c1917; line-height: 1.45; }
h1 { font-size: 17px; margin: 0 0 2px; color: #0f766e; }
table { width: 100%; border-collapse: collapse; }
.kepala td { vertical-align: top; padding: 0; }
.kepala .kanan { text-align: right; }
.garis { border-top: 1.5px solid #0f766e; margin: 10px 0 12px; }
.isi th { text-align: left; background: #f0f7f6; padding: 5px 6px; border-bottom: 1px solid #0f766e; font-size: 8.5px; }
.isi td { padding: 5px 6px; border-bottom: 1px solid #e7e5e4; vertical-align: top; }
.isi .r, .r { text-align: right; }
.redup { color: #6f6862; }
.info td { padding: 1px 8px 1px 0; vertical-align: top; }
.total td { padding: 3px 6px; }
.total .besar td { font-size: 12px; font-weight: bold; border-top: 1px solid #1c1917; }
.ttd td { width: 33%; text-align: center; padding-top: 22px; }
.ttd .ruang { height: 46px; }
.kaki { position: fixed; bottom: -30px; left: 0; right: 0; text-align: center; font-size: 7.5px; color: #8a827b; }
.kaki a { color: #0f766e; }
</style></head><body>
<div class="kaki">{{ config('erp.brand.before') }}<a href="{{ config('erp.brand.url') }}">{{ config('erp.brand.link_text') }}</a></div>
<table class="kepala"><tr><td style="width:55%">@if (! empty($logo))<img src="{{ $logo }}" style="max-height:44px;max-width:170px"><br>@endif<b style="font-size:12px">{{ $c->legal_name ?: $c->name }}</b><br>{{ trim($c->address.' '.$c->city) }}<br>{{ collect([$c->phone, $c->email, $c->npwp ? 'NPWP '.$c->npwp : null])->filter()->implode(' · ') }}</td>
<td class="kanan"><h1>@yield('judul')</h1>@yield('nomor')</td></tr></table>
<div class="garis"></div>
@yield('isi')
</body></html>
