<x-layouts.portal :title="__('nav.reports')">
    <x-page-header :title="__('reports.title')" :subtitle="__('reports.intro')" />
    <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
        @foreach ($reports as $r)
            @continue($r === 'audit_summary' && ! auth()->user()->hasPermission('audit.view'))
            <article class="card card-pad space-y-3">
                <h2 class="text-xl font-bold">{{ __('reports.r_'.$r) }}</h2>
                <p class="text-sm muted">{{ __('reports.d_'.$r) }}</p>
                <div class="flex flex-wrap gap-2">
                    <a class="btn btn-ghost btn-sm" href="{{ route('admin.reports.export', [$r, 'format' => 'html']) }}" target="_blank" rel="noopener">{{ __('reports.print') }}</a>
                    <a class="btn btn-ghost btn-sm" href="{{ route('admin.reports.export', [$r, 'format' => 'csv']) }}">CSV</a>
                    <a class="btn btn-ghost btn-sm" href="{{ route('admin.reports.export', [$r, 'format' => 'pdf']) }}">PDF</a>
                </div>
                @if (in_array($r, $privateCapable) && auth()->user()->hasPermission('reports.export_private'))
                    <div class="border-t hairline pt-2 text-sm"><span class="badge badge-warn">{{ __('reports.private') }}</span>
                        <a class="underline ml-2" href="{{ route('admin.reports.export', [$r, 'format' => 'csv', 'private' => 1]) }}">CSV</a> ·
                        <a class="underline" href="{{ route('admin.reports.export', [$r, 'format' => 'pdf', 'private' => 1]) }}">PDF</a>
                        <p class="hint mt-1">{{ __('reports.private_hint') }}</p></div>
                @endif
            </article>
        @endforeach
    </div>
</x-layouts.portal>
