@php
    $editing = $player !== null;
    $alumniYear = (int) $team->tournament->alumni_birth_year;
    $curCat = old('category', $player?->category?->value);
@endphp
<x-layouts.portal :title="$editing ? __('player.edit_title') : __('player.add_title')">
    <x-page-header :title="$editing ? __('player.edit_title').' · '.$player->code : __('player.add_title')" :subtitle="$team->name" />

    <form method="POST" action="{{ $editing ? route('captain.players.update', $player) : route('captain.players.store') }}" enctype="multipart/form-data"
          class="grid gap-6 xl:grid-cols-[1fr_320px]" data-eligibility-url="{{ route('captain.players.eligibility') }}" data-alumni-year="{{ $alumniYear }}" @if ($editing) data-player-id="{{ $player->id }}" data-birth-year="{{ $player->birth_year }}" @endif data-preserve novalidate>
        @csrf
        @if ($editing) @method('PUT') @endif

        <div class="space-y-6 min-w-0">
            <section class="card card-pad space-y-4" aria-labelledby="id-title">
                <h2 id="id-title" class="text-2xl font-bold">{{ __('player.section_identity') }}</h2>
                <div class="field">
                    <label class="label" for="mykad">{{ __('fields.mykad') }}@unless ($editing)<span class="req">*</span>@endunless</label>
                    <input class="input font-mono" id="mykad" name="mykad" inputmode="numeric" autocomplete="off" data-format="mykad" placeholder="{{ $editing ? $player->maskedMyKad() : 'XXXXXX-XX-XXXX' }}"
                           maxlength="20" @unless ($editing) required @endunless data-sensitive aria-describedby="mykad-hint" @error('mykad') aria-invalid="true" @enderror>
                    <p id="mykad-hint" class="hint">{{ $editing ? __('player.mykad_keep_hint') : __('player.mykad_hint') }}</p>
                    <x-error for="mykad" />
                </div>
                <div id="eligibility-result" aria-live="polite" data-passed="{{ __('eligibility.passed_title') }}" data-failed="{{ __('eligibility.failed_title') }}"
                     data-slow-down="{{ __('eligibility.slow_down') }}" data-network-error="{{ __('eligibility.network_error') }}"></div>

                <fieldset class="field" id="category-field">
                    <legend class="label">{{ __('fields.category') }}<span class="req">*</span></legend>
                    <div class="grid gap-3 sm:grid-cols-2">
                        @foreach (['ALUMNI', 'IMPORT'] as $c)
                            <label class="card card-pad flex items-start gap-3 cursor-pointer has-[:disabled]:opacity-50">
                                <input type="radio" name="category" value="{{ $c }}" class="mt-1 h-5 w-5" required @checked($curCat === $c) data-category-option>
                                <span><strong>{{ __('status.'.$c) }}</strong><span class="hint block">{{ __('player.cat_'.strtolower($c).'_hint', ['year' => $alumniYear, 'school' => $team->school?->name]) }}</span></span>
                            </label>
                        @endforeach
                    </div>
                    <p class="hint">{{ __('player.category_rule', ['year' => $alumniYear]) }}</p>
                    <x-error for="category" />
                </fieldset>

                <div class="field" data-cat="ALUMNI" @if ($curCat !== 'ALUMNI') hidden @endif>
                    <span class="label">{{ __('fields.original_school') }}</span>
                    <p class="input bg-transparent">{{ $team->school?->name }}</p>
                    <p class="hint">{{ __('player.alumni_school_note') }}</p>
                </div>
                <div class="field" data-cat="IMPORT" @if ($curCat !== 'IMPORT') hidden @endif>
                    <label class="label" for="original_school_name">{{ __('fields.original_school_name') }}<span class="req">*</span></label>
                    <input class="input input-upper" id="original_school_name" name="original_school_name" data-format="upper" maxlength="150" autocomplete="off"
                           value="{{ old('original_school_name', $player?->original_school_name ?? ($player?->category?->value === 'IMPORT' ? $player?->originalSchool?->name : '')) }}" @error('original_school_name') aria-invalid="true" @enderror>
                    <p class="hint">{{ __('player.import_school_hint') }}</p>
                    <x-error for="original_school_name" />
                </div>
            </section>

            <fieldset id="gated-fields" class="space-y-6 min-w-0 disabled:opacity-60">
                <legend class="sr-only">{{ __('player.section_details') }}</legend>
                <section class="card card-pad space-y-4" aria-labelledby="det-title">
                    <h2 id="det-title" class="text-2xl font-bold">{{ __('player.section_details') }}</h2>
                    <div class="field">
                        <label class="label" for="full_name">{{ __('fields.full_name') }}<span class="req">*</span></label>
                        <input class="input input-upper" id="full_name" name="full_name" data-format="upper" maxlength="150" required data-sensitive value="{{ old('full_name', $private['full_name'] ?? '') }}" @error('full_name') aria-invalid="true" @enderror>
                        <p class="hint">{{ __('player.name_hint') }}</p>
                        <x-error for="full_name" />
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="field">
                            <label class="label" for="phone">{{ __('fields.phone') }}<span class="req">*</span></label>
                            <input class="input" id="phone" name="phone" type="tel" inputmode="tel" data-format="phone" placeholder="012-3456789" required data-sensitive
                                   value="{{ old('phone', isset($private['phone']) ? \App\Services\Normalizers\PhoneNormalizer::displayFromCanonical($private['phone']) : '') }}">
                            <x-error for="phone" />
                        </div>
                        <div class="field">
                            <label class="label" for="email">{{ __('fields.email') }}<span class="req">*</span></label>
                            <input class="input" id="email" name="email" type="email" required data-sensitive value="{{ old('email', $private['email'] ?? '') }}">
                            <x-error for="email" />
                        </div>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="field">
                            <label class="label" for="spm_candidate_no">{{ __('fields.spm_no') }}@unless ($editing && ($private['spm_candidate_no'] ?? null))<span class="req">*</span>@endunless</label>
                            <input class="input input-upper font-mono" id="spm_candidate_no" name="spm_candidate_no" data-format="upper" maxlength="30" data-sensitive
                                   placeholder="{{ $editing && ($private['spm_candidate_no'] ?? null) ? __('player.spm_keep') : '' }}">
                            <p class="hint">{{ __('player.spm_hint') }}</p>
                            <x-error for="spm_candidate_no" />
                        </div>
                        <div class="field">
                            <label class="label" for="spm_exam_year">{{ __('fields.spm_year') }}<span class="req">*</span></label>
                            <input class="input" id="spm_exam_year" name="spm_exam_year" inputmode="numeric" maxlength="4" value="{{ old('spm_exam_year', $player?->spm_exam_year) }}">
                            <x-error for="spm_exam_year" />
                        </div>
                    </div>
                </section>

                <section class="card card-pad space-y-4" aria-labelledby="jer-title">
                    <h2 id="jer-title" class="text-2xl font-bold">{{ __('player.section_jersey') }}</h2>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="field">
                            <label class="label" for="home_jersey">{{ __('fields.home_jersey') }}<span class="req">*</span></label>
                            <input class="input" id="home_jersey" name="home_jersey" type="number" inputmode="numeric" min="0" max="99" step="1" required value="{{ old('home_jersey', $player?->home_jersey) }}">
                            <x-error for="home_jersey" />
                        </div>
                        <div class="field">
                            <label class="label" for="away_jersey">{{ __('fields.away_jersey') }}</label>
                            <input class="input" id="away_jersey" name="away_jersey" type="number" inputmode="numeric" min="0" max="99" step="1" value="{{ old('away_jersey', $player?->away_jersey) }}">
                            <p class="hint">{{ __('player.away_hint') }}</p>
                            <x-error for="away_jersey" />
                        </div>
                    </div>
                </section>

                <section class="card card-pad space-y-4" aria-labelledby="doc-title">
                    <h2 id="doc-title" class="text-2xl font-bold">{{ __('player.section_documents') }}</h2>
                    <div class="field">
                        <label class="label" for="photo">{{ __('fields.photo') }}@unless ($editing)<span class="req">*</span>@endunless</label>
                        @if ($editing && $player->photo_document_id)<img src="{{ route('documents.show', $player->photo_document_id) }}" alt="{{ __('player.current_photo') }}" class="h-28 w-21 rounded border hairline object-cover">@endif
                        <input class="input" id="photo" name="photo" type="file" accept="image/jpeg,image/png" data-crop="portrait" data-preview="photo-preview" @unless ($editing) required @endunless>
                        <p class="hint">{{ __('player.photo_hint') }}</p>
                        <div id="photo-preview"></div>
                        <x-error for="photo" />
                    </div>
                    <div class="field">
                        <label class="label" for="certificate">{{ __('fields.certificate') }}@unless ($editing && $player->certificate_document_id)<span class="req">*</span>@endunless</label>
                        @if ($editing && $player->certificate_document_id)<a class="underline text-sm" href="{{ route('documents.show', $player->certificate_document_id) }}?download=1">{{ __('player.current_certificate') }}</a>@endif
                        <input class="input" id="certificate" name="certificate" type="file" accept="application/pdf,image/jpeg,image/png" data-preview="cert-preview">
                        <p class="hint">{{ __('player.certificate_hint') }}</p>
                        <div id="cert-preview"></div>
                        <x-error for="certificate" />
                    </div>
                    @php $gAge = (int) $team->tournament->setting('guardian_consent_age'); $needsGuardian = (bool) ($player?->eligibility_snapshot['requires_guardian_consent'] ?? false); @endphp
                    <div class="field" data-guardian-required @unless ($needsGuardian) hidden @endunless>
                        <label class="label" for="guardian_consent">{{ __('fields.guardian_consent') }}<span class="req">*</span></label>
                        @if ($editing && $player->guardian_document_id)<a class="underline text-sm" href="{{ route('documents.show', $player->guardian_document_id) }}?download=1">{{ __('player.current_guardian') }}</a>@endif
                        <input class="input" id="guardian_consent" name="guardian_consent" type="file" accept="application/pdf,image/jpeg,image/png" data-preview="guardian-preview">
                        <p class="hint">{{ __('player.guardian_hint', ['age' => $gAge]) }}</p>
                        <div id="guardian-preview"></div>
                        <x-error for="guardian_consent" />
                    </div>
                </section>

                @unless ($editing)
                    <label class="card card-pad flex items-start gap-3 text-sm">
                        <input type="checkbox" name="declaration" value="1" class="mt-1 h-5 w-5" required>
                        <span>{{ __('player.declaration') }}</span>
                    </label>
                    <x-error for="declaration" />
                @endunless
            </fieldset>
        </div>

        <aside class="space-y-4">
            <section class="card card-pad text-sm space-y-2">
                <h2 class="text-xl font-bold">{{ __('player.squad_status') }}</h2>
                <p>{{ __('squad.total') }}: <strong>{{ $summary['total'] }}/{{ $summary['max'] }}</strong></p>
                <p>{{ __('status.IMPORT') }}: <strong>{{ $summary['imports'] }}/{{ $summary['max_imports'] }}</strong></p>
                <p class="hint">{{ __('player.rules_hint') }}</p>
            </section>
            <button class="btn btn-primary w-full" type="submit">{{ $editing ? __('app.save_changes') : __('player.submit') }}</button>
            <a href="{{ route('captain.players.index') }}" class="btn btn-ghost w-full">{{ __('app.cancel') }}</a>
        </aside>
    </form>
    <x-crop-dialog />
</x-layouts.portal>
