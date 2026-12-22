<!DOCTYPE html><html><head><meta charset="utf-8"><style>
* { font-family: 'DejaVu Sans', sans-serif; } body { font-size: 8pt; } h1 { font-size: 13pt; margin: 0 0 2mm; }
table { width: 100%; border-collapse: collapse; } th, td { border: 0.2mm solid #999; padding: 1mm; text-align: left; vertical-align: middle; }
th { background: #eee; font-size: 7pt; } img { width: 12mm; height: 16mm; } .note { font-size: 7pt; color: #444; margin-bottom: 3mm; }
</style></head><body>
<h1>{{ $t->name }} — {{ __('checkin.emergency_list') }}</h1>
<p class="note">{{ __('checkin.emergency_note', ['time' => now()->timezone($t->timezone)->format('d M Y H:i')]) }}</p>
<table><thead><tr><th></th><th>ID</th><th>{{ __('nav.teams') }}</th><th>{{ __('fields.category') }}</th><th>{{ __('cards.birth_year') }}</th><th>H/A</th><th>MyKad</th><th>{{ __('checkin.tick') }}</th></tr></thead><tbody>
@foreach ($rows as $r)
<tr><td>@if ($r['photo'])<img src="{{ $r['photo'] }}" alt="">@endif</td><td>{{ $r['code'] }}</td><td>{{ $r['team'] }}</td><td>{{ $r['category'] }}</td><td>{{ $r['birth_year'] }}</td><td>{{ $r['home'] }}/{{ $r['away'] }}</td><td>…{{ $r['last4'] }}</td><td style="width:14mm"></td></tr>
@endforeach
</tbody></table></body></html>
