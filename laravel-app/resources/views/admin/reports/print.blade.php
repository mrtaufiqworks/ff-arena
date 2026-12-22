<x-layouts.base :title="$r['title']" robots="noindex,nofollow">
    <main id="main" class="p-6 print:p-0">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-2 print:hidden">
            <a class="btn btn-ghost btn-sm" href="{{ route('admin.reports.index') }}">← {{ __('nav.reports') }}</a>
            <span class="hint">{{ __('reports.print_hint') }}</span>
        </div>
        <h1 class="text-3xl font-bold">{{ $r['title'] }}</h1>
        <p class="subtle text-sm mb-4">{{ $t->name }} · {{ now()->timezone($t->timezone)->format('d M Y H:i') }} @if ($private)· <strong>{{ __('reports.confidential') }}</strong>@endif</p>
        <div class="table-wrap print:border-0">
            <table class="table text-xs">
                <thead><tr>@foreach ($r['headers'] as $h)<th scope="col">{{ $h }}</th>@endforeach</tr></thead>
                <tbody>@forelse ($r['rows'] as $row)<tr>@foreach ($row as $c)<td>{{ $c }}</td>@endforeach</tr>@empty<tr><td colspan="{{ count($r['headers']) }}" class="muted">{{ __('app.no_results') }}</td></tr>@endforelse</tbody>
            </table>
        </div>
    </main>
</x-layouts.base>
