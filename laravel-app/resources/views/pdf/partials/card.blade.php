<div class="card">
    <div class="band">@for ($i = 0; $i < 7; $i++)<span style="background: {{ $colors[$i] }}"></span>@endfor</div>
    <div class="title">{{ mb_strtoupper($d['tournament']->name) }}</div>
    <div class="sub">{{ __('cards.official_card') }} · {{ $d['tournament']->tournament_date->format('d M Y') }}</div>
    <div class="photo">@if ($d['photo_uri'])<img src="{{ $d['photo_uri'] }}" alt="">@endif</div>
    <div class="info">
        <div class="name">{{ $d['name'] }}</div>
        <div class="code">{{ $d['player']->code }}</div>
        <div class="team">{{ $d['team'] }}</div>
        <div class="school">{{ $d['school'] }}</div>
        <table class="kv">
            <tr><td>{{ __('cards.category') }}</td><td class="v">{{ __('status.'.$d['player']->category->value) }}</td></tr>
            <tr><td>{{ __('cards.birth_year') }}</td><td class="v">{{ $d['player']->birth_year }}</td></tr>
            <tr><td>{{ __('cards.home') }} / {{ __('cards.away') }}</td><td class="v">{{ $d['player']->home_jersey }} / {{ $d['player']->away_effective }}</td></tr>
        </table>
    </div>
    @if ($d['active'] && $d['qr_uri'])
        <div class="qr"><img src="{{ $d['qr_uri'] }}" alt=""></div>
        <div class="ver">v{{ $d['version'] }}</div>
        <div class="status ok">{{ mb_strtoupper(__('cards.status_valid')) }}</div>
    @else
        <div class="wm">{{ __('cards.watermark') }}</div>
        <div class="status bad">{{ mb_strtoupper(__('cards.status_pending')) }}</div>
    @endif
</div>
