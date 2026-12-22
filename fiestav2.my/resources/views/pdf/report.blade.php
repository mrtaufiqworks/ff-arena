<!DOCTYPE html><html><head><meta charset="utf-8"><style>
@page { margin: 12mm; } * { font-family: 'DejaVu Sans', sans-serif; } body { font-size: 7.5pt; color: #111; }
h1 { font-size: 14pt; margin: 0; } .meta { color: #555; margin: 1mm 0 4mm; }
table { width: 100%; border-collapse: collapse; } th { background: #eee; text-align: left; font-size: 6.8pt; } th, td { border: 0.2mm solid #bbb; padding: 1mm; }
.conf { color: #b3261e; font-weight: bold; }
</style></head><body>
<h1>{{ $r['title'] }}</h1>
<p class="meta">{{ $t->name }} · {{ now()->timezone($t->timezone)->format('d M Y H:i') }} @if ($private)<span class="conf">· {{ __('reports.confidential') }}</span>@endif</p>
<table><thead><tr>@foreach ($r['headers'] as $h)<th>{{ $h }}</th>@endforeach</tr></thead>
<tbody>@forelse ($r['rows'] as $row)<tr>@foreach ($row as $c)<td>{{ $c }}</td>@endforeach</tr>@empty<tr><td colspan="{{ count($r['headers']) }}">—</td></tr>@endforelse</tbody></table>
</body></html>
