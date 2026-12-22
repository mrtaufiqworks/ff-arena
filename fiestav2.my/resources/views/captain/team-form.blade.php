<x-layouts.portal :title="$team ? __('team.edit_title') : __('team.create_title')">
    <x-page-header :title="$team ? __('team.edit_title') : __('team.create_title')" :subtitle="$tournament->name" />
    @if (! $windowOpen)
        <div class="alert alert-info">{{ __('errors.window_closed', ['window' => __('windows.TEAM')]) }}</div>
    @else
        <form method="POST" action="{{ $team ? route('captain.team.update') : route('captain.team.store') }}" enctype="multipart/form-data" class="card card-pad max-w-2xl space-y-5" data-preserve novalidate>
            @csrf
            @if ($team) @method('PUT') @endif
            <div class="field">
                <label class="label" for="name">{{ __('fields.team_name') }}<span class="req">*</span></label>
                <input class="input input-upper" id="name" name="name" data-format="upper" maxlength="{{ $tournament->team_name_max_length }}" required value="{{ old('name', $team?->name) }}" @error('name') aria-invalid="true" @enderror>
                <p class="hint">{{ __('team.name_hint', ['max' => $tournament->team_name_max_length]) }}</p>
                <x-error for="name" />
            </div>
            <div class="field">
                <label class="label" for="school_id">{{ __('fields.school') }}<span class="req">*</span></label>
                <input class="input" type="search" id="school_search" data-filter-for="school_id" placeholder="{{ __('team.search_school') }}" aria-label="{{ __('team.search_school') }}" autocomplete="off">
                <select class="select" id="school_id" name="school_id" required @error('school_id') aria-invalid="true" @enderror>
                    <option value="">{{ __('app.select') }}</option>
                    @foreach ($schools as $s)
                        <option value="{{ $s->id }}" @selected(old('school_id', $team?->school_id) === $s->id)>{{ $s->name }}</option>
                    @endforeach
                </select>
                <p id="school-hint" class="hint">{{ __('team.school_hint') }}</p>
                <x-error for="school_id" />
            </div>
            <div class="field">
                <label class="label" for="logo">{{ __('fields.team_logo') }}@unless ($team)<span class="req">*</span>@endunless</label>
                @if ($team?->logoUrl())<img src="{{ $team->logoUrl() }}" alt="{{ __('team.current_logo') }}" class="h-20 w-20 rounded border hairline object-contain bg-white">@endif
                <input class="input" id="logo" name="logo" type="file" accept="image/png,image/jpeg" data-crop="square" data-preview="logo-preview" @unless ($team) required @endunless>
                <p class="hint">{{ __('team.logo_hint') }}</p>
                <div id="logo-preview" class="space-y-2"></div>
                <x-error for="logo" />
            </div>
            <div class="flex flex-wrap gap-2">
                <button class="btn btn-primary" type="submit">{{ $team ? __('app.save_changes') : __('team.create_draft') }}</button>
                <a class="btn btn-ghost" href="{{ $team ? route('captain.team.show') : route('captain.dashboard') }}">{{ __('app.cancel') }}</a>
            </div>
        </form>

        <details class="card card-pad max-w-2xl mt-6">
            <summary class="cursor-pointer font-semibold">{{ __('school.not_listed') }}</summary>
            <form method="POST" action="{{ route('captain.schools.request') }}" class="mt-4 grid gap-3 sm:grid-cols-3">
                @csrf
                <div class="field sm:col-span-3"><label class="label" for="req_name">{{ __('fields.school_name') }}</label><input class="input input-upper" id="req_name" name="name" data-format="upper" required maxlength="160"></div>
                <div class="field"><label class="label" for="req_cat">{{ __('fields.category') }}</label>
                    <select class="select" id="req_cat" name="category">@foreach (['SBP', 'MRSM', 'SMK', 'OTHER'] as $c)<option value="{{ $c }}">{{ __('school.cat_'.$c) }}</option>@endforeach</select></div>
                <div class="field"><label class="label" for="req_state">{{ __('fields.state') }}</label><input class="input" id="req_state" name="state" maxlength="40"></div>
                <div class="flex items-end"><button class="btn btn-ghost w-full" type="submit">{{ __('school.request_button') }}</button></div>
            </form>
        </details>
    @endif
    <x-crop-dialog />
</x-layouts.portal>
