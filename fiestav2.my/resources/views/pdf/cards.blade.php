<!DOCTYPE html>
<html><head><meta charset="utf-8">
<style>
    @page { margin: {{ $single ? '0' : '12mm 19mm' }}; }
    * { font-family: 'DejaVu Sans', sans-serif; }
    body { margin: 0; }
    .card { width: 86mm; height: 54mm; position: relative; overflow: hidden; border: {{ $single ? '0' : '0.2mm dashed #999' }}; background: #fff; }
    .band { height: 2mm; }
    .band span { display: inline-block; width: 12.28mm; height: 2mm; }
    .title { position: absolute; left: 3mm; top: 3.2mm; font-size: 7.6pt; font-weight: bold; letter-spacing: .2pt; }
    .sub { position: absolute; left: 3mm; top: 7mm; font-size: 4.8pt; color: #555; }
    .photo { position: absolute; left: 3mm; top: 11mm; width: 22mm; height: 29.3mm; background: #ebe8e0; }
    .photo img { width: 22mm; height: 29.3mm; }
    .info { position: absolute; left: 27.5mm; top: 11mm; width: 33mm; }
    .name { font-size: 7.2pt; font-weight: bold; line-height: 1.1; }
    .code { font-size: 5.4pt; color: #555; margin-top: .6mm; }
    .team { font-size: 6pt; font-weight: bold; margin-top: 1.4mm; }
    .school { font-size: 4.6pt; color: #555; }
    table.kv { margin-top: 1.4mm; border-collapse: collapse; }
    table.kv td { font-size: 4.6pt; padding: .25mm 0; color: #555; }
    table.kv td.v { font-size: 6.4pt; font-weight: bold; color: #111; padding-left: 1.5mm; }
    .qr { position: absolute; right: 2.5mm; bottom: 4mm; width: 21mm; height: 21mm; }
    .qr img { width: 21mm; height: 21mm; }
    .ver { position: absolute; right: 3mm; bottom: 1.5mm; font-size: 4pt; color: #777; }
    .status { position: absolute; left: 3mm; bottom: 3.5mm; font-size: 5.6pt; font-weight: bold; }
    .ok { color: #146c3e; } .bad { color: #b3261e; }
    .wm { position: absolute; left: 22mm; top: 24mm; font-size: 26pt; font-weight: bold; color: rgba(179,38,30,.25); transform: rotate(-18deg); }
    table.sheet td { padding: 0 0 0 0; vertical-align: top; }
    .pb { page-break-after: always; }
</style></head>
<body>
@php $colors = ['#e4362b','#f28c28','#f5c400','#1e9e5a','#1f5fd6','#6b3fa0','#5fd3b3']; @endphp
@if ($single)
    @include('pdf.partials.card', ['d' => $cards->first(), 'colors' => $colors])
@else
    @foreach ($cards->chunk(10) as $page)
        <table class="sheet" cellspacing="0" cellpadding="0">
            @foreach ($page->chunk(2) as $row)
                <tr>@foreach ($row as $d)<td>@include('pdf.partials.card', ['d' => $d, 'colors' => $colors])</td>@endforeach</tr>
            @endforeach
        </table>
        @if (! $loop->last)<div class="pb"></div>@endif
    @endforeach
@endif
</body></html>
