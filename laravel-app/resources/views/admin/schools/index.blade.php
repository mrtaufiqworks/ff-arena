<x-layouts.portal :title="__('nav.schools')">
    <x-page-header :title="__('school.title')" />
    @if ($requests->isNotEmpty())
        <section class="card card-pad mb-6">
            <h2 class="text-2xl font-bold mb-3">{{ __('school.pending_requests') }}</h2>
            <ul class="space-y-3">
                @foreach ($requests as $r)
                    <li class="flex flex-wrap items-center justify-between gap-2 border-b hairline pb-3">
                        <span><strong>{{ $r->name }}</strong> · {{ __('school.cat_'.$r->category) }} · {{ $r->state }} <span class="subtle text-xs">({{ $r->requester?->code }})</span></span>
                        <span class="flex gap-2">
                            <form method="POST" action="{{ route('admin.schools.requests.decide', $r) }}">@csrf<input type="hidden" name="decision" value="APPROVED"><button class="btn btn-ok btn-sm">{{ __('admin.approve') }}</button></form>
                            <form method="POST" action="{{ route('admin.schools.requests.decide', $r) }}">@csrf<input type="hidden" name="decision" value="REJECTED"><button class="btn btn-danger btn-sm">{{ __('admin.reject') }}</button></form>
                        </span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
    <div class="grid gap-6 lg:grid-cols-2 mb-6">
        <form method="POST" action="{{ route('admin.schools.store') }}" class="card card-pad space-y-3">@csrf
            <h2 class="text-xl font-bold">{{ __('school.add') }}</h2>
            <div class="field"><label class="label" for="name">{{ __('fields.school_name') }}</label><input class="input input-upper" id="name" name="name" data-format="upper" required></div>
            <div class="grid grid-cols-2 gap-3">
                <div class="field"><label class="label" for="category">{{ __('fields.category') }}</label><select class="select" id="category" name="category">@foreach (['SBP', 'MRSM', 'SMK', 'OTHER'] as $c)<option value="{{ $c }}">{{ __('school.cat_'.$c) }}</option>@endforeach</select></div>
                <div class="field"><label class="label" for="state">{{ __('fields.state') }}</label><input class="input" id="state" name="state"></div>
            </div>
            <button class="btn btn-primary">{{ __('app.save') }}</button>
        </form>
        <form method="POST" action="{{ route('admin.schools.import') }}" enctype="multipart/form-data" class="card card-pad space-y-3">@csrf
            <h2 class="text-xl font-bold">{{ __('school.import') }}</h2>
            <p class="hint">{{ __('school.import_hint') }}</p>
            <input class="input" type="file" name="csv" accept=".csv,text/csv" required aria-label="CSV">
            <button class="btn btn-primary">{{ __('school.import_button') }}</button>
        </form>
    </div>
    <form method="POST" action="{{ route('admin.schools.bulk') }}" class="card card-pad space-y-3 mb-6">@csrf
        <h2 class="text-xl font-bold">{{ __('school.bulk') }}</h2>
        <label class="label" for="lines">{{ __('school.bulk_label') }}</label>
        <textarea class="textarea font-mono text-sm" id="lines" name="lines" rows="8" placeholder="SEKOLAH MENENGAH SAINS SELANGOR | SBP | SELANGOR&#10;MRSM KUALA KLAWANG | MRSM | NEGERI SEMBILAN&#10;SMK BANDAR BARU SALAK TINGGI | SMK | SELANGOR" required></textarea>
        <p class="hint">{{ __('school.bulk_hint') }}</p>
        <button class="btn btn-primary">{{ __('school.bulk_button') }}</button>
    </form>
    <form method="GET" class="mb-3 flex gap-2" role="search"><input class="input max-w-sm" name="q" value="{{ request('q') }}" aria-label="{{ __('app.search') }}" placeholder="{{ __('team.search_school') }}"><button class="btn btn-ghost">{{ __('app.search') }}</button></form>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>{{ __('fields.school_name') }}</th><th>{{ __('fields.category') }}</th><th>{{ __('fields.state') }}</th><th>{{ __('fields.status') }}</th><th></th></tr></thead>
            <tbody>
            @forelse ($schools as $s)
                <tr><td>{{ $s->name }}</td><td>{{ __('school.cat_'.$s->category) }}</td><td>{{ $s->state ?? '—' }}</td>
                    <td><span class="badge {{ $s->is_active ? 'badge-ok' : 'badge-neutral' }}">{{ $s->is_active ? __('app.active') : __('app.inactive') }}</span></td>
                    <td class="flex flex-wrap gap-1">
                        <form method="POST" action="{{ route('admin.schools.toggle', $s) }}">@csrf<button class="btn btn-ghost btn-sm">{{ $s->is_active ? __('app.deactivate') : __('app.activate') }}</button></form>
                        <details><summary class="btn btn-ghost btn-sm list-none cursor-pointer">{{ __('app.edit') }}</summary>
                            <form method="POST" action="{{ route('admin.schools.update', $s) }}" class="mt-2 grid gap-2 min-w-[16rem]">@csrf @method('PUT')
                                <input class="input input-upper" name="name" value="{{ $s->name }}" data-format="upper" aria-label="{{ __('fields.school_name') }}" required>
                                <select class="select" name="category" aria-label="{{ __('fields.category') }}">@foreach (['SBP', 'MRSM', 'SMK', 'OTHER'] as $c)<option value="{{ $c }}" @selected($s->category === $c)>{{ __('school.cat_'.$c) }}</option>@endforeach</select>
                                <input class="input" name="state" value="{{ $s->state }}" aria-label="{{ __('fields.state') }}">
                                <button class="btn btn-primary btn-sm">{{ __('app.save') }}</button>
                            </form></details>
                    </td></tr>
            @empty
                <tr><td colspan="5" class="muted">{{ __('school.empty') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $schools->links() }}</div>
</x-layouts.portal>
