<x-layouts.portal :title="$player->code">
    <x-page-header :title="$player->code" :subtitle="$player->team->name.' · '.($player->team->school?->name ?? '')">
        <x-slot:actions><x-status :value="$player->status" /><x-status :value="$player->sync_status" /></x-slot:actions>
    </x-page-header>

    <div class="grid gap-6 xl:grid-cols-[1fr_360px]">
        <div class="space-y-6 min-w-0">
            <section class="card card-pad grid gap-6 md:grid-cols-[180px_1fr]">
                <div>
                    @if ($player->photo_document_id)
                        <img src="{{ route('documents.show', $player->photo_document_id) }}" alt="{{ __('admin.registered_photo') }}" class="w-full rounded border hairline object-cover aspect-[3/4]">
                    @else
                        <div class="aspect-[3/4] grid place-items-center border hairline rounded muted text-sm">{{ __('errors.photo_missing') }}</div>
                    @endif
                </div>
                <dl class="grid gap-3 text-sm sm:grid-cols-2">
                    @if ($private)
                        <div class="sm:col-span-2"><dt class="stat-label">{{ __('fields.full_name') }}</dt><dd class="text-lg font-semibold">{{ $private['full_name'] }}</dd></div>
                        <div><dt class="stat-label">{{ __('fields.mykad') }}</dt><dd class="font-mono">{{ $private['mykad_display'] }}</dd></div>
                        <div><dt class="stat-label">{{ __('fields.dob') }}</dt><dd>{{ $private['date_of_birth'] }}</dd></div>
                        <div><dt class="stat-label">{{ __('fields.phone') }}</dt><dd>{{ $private['phone_display'] }}</dd></div>
                        <div><dt class="stat-label">{{ __('fields.email') }}</dt><dd class="break-all">{{ $private['email'] }}</dd></div>
                        <div><dt class="stat-label">{{ __('fields.spm_no') }}</dt><dd class="font-mono">{{ $private['spm_candidate_no'] ?? '—' }}</dd></div>
                        <div><dt class="stat-label">{{ __('fields.spm_year') }}</dt><dd>{{ $private['spm_exam_year'] ?? '—' }}</dd></div>
                    @elseif ($vaultError)
                        <div class="sm:col-span-2 alert alert-warn">{{ __('errors.private_data_unavailable') }}</div>
                    @else
                        <div class="sm:col-span-2"><dt class="stat-label">{{ __('fields.mykad') }}</dt><dd class="font-mono">{{ $player->maskedMyKad() }}</dd></div>
                    @endif
                    <div><dt class="stat-label">{{ __('fields.category') }}</dt><dd>{{ __('status.'.$player->category->value) }}</dd></div>
                    <div><dt class="stat-label">{{ __('admin.birth_year') }}</dt><dd>{{ $player->birth_year }} ({{ __('admin.age_on_date', ['age' => $player->eligibility_snapshot['age'] ?? '?']) }})</dd></div>
                    <div><dt class="stat-label">{{ __('fields.original_school') }}</dt><dd>{{ $player->originalSchoolLabel() ?? '—' }}</dd></div>
                    <div><dt class="stat-label">{{ __('admin.represented_school') }}</dt><dd>{{ $player->team->school?->name }}</dd></div>
                    <div><dt class="stat-label">{{ __('player.home') }} / {{ __('player.away') }}</dt><dd>{{ $player->home_jersey }} / {{ $player->away_effective }}</dd></div>
                    @if ($player->guardian_document_id)
                        <div><dt class="stat-label">{{ __('fields.guardian_consent') }}</dt><dd><a class="underline" href="{{ route('documents.show', $player->guardian_document_id) }}?download=1">{{ __('admin.download') }}</a></dd></div>
                    @endif
                    <div><dt class="stat-label">{{ __('fields.certificate') }}</dt><dd>@if ($player->certificate_document_id)<a class="underline" href="{{ route('documents.show', $player->certificate_document_id) }}?download=1">{{ __('admin.download') }}</a> <x-status :value="$player->certificate->verification_status" />@else — @endif</dd></div>
                </dl>
            </section>
            @if ($player->century_ambiguous)<div class="alert alert-warn">{{ __('eligibility.century_ambiguous') }}</div>@endif
            @if (($player->eligibility_snapshot['requires_guardian_consent'] ?? false))<div class="alert alert-warn">{{ __('eligibility.guardian_required', ['age' => (int) $player->tournament->setting('guardian_consent_age')]) }}</div>@endif

            <section class="card card-pad">
                <h2 class="text-xl font-bold mb-2">{{ __('admin.verification_checklist') }}</h2>
                <ul class="list-disc pl-5 text-sm space-y-1">
                    @foreach (__('admin.checklist_items') as $item)<li>{{ $item }}</li>@endforeach
                </ul>
            </section>

            <section class="card card-pad">
                <h2 class="text-xl font-bold mb-2">{{ __('admin.history') }}</h2>
                <ul class="text-sm space-y-1">
                    @forelse ($amendments as $a)
                        <li>{{ $a->created_at->timezone(config('ffarena.display_timezone'))->format('d M Y H:i') }} — {{ $a->action }}</li>
                    @empty
                        <li class="muted">{{ __('app.none_yet') }}</li>
                    @endforelse
                </ul>
            </section>
        </div>

        <aside class="space-y-4">
            @if ($player->status->canTransitionTo(\App\Enums\PlayerStatus::UNDER_REVIEW) && $player->status->value === 'SUBMITTED')
                <form method="POST" action="{{ route('admin.players.review', $player) }}">@csrf<button class="btn btn-ghost w-full">{{ __('admin.mark_under_review') }}</button></form>
            @endif
            @if ($player->status->canTransitionTo(\App\Enums\PlayerStatus::APPROVED))
                <form method="POST" action="{{ route('admin.players.approve', $player) }}" class="card card-pad" data-confirm="{{ __('admin.confirm_approve_player') }}">@csrf
                    <p class="hint mb-2">{{ __('admin.approve_player_hint') }}</p>
                    <button class="btn btn-ok w-full" @disabled($player->sync_status !== 'SYNCED')>{{ __('admin.approve') }}</button>
                    @if ($player->sync_status !== 'SYNCED')<p class="hint mt-2">{{ __('errors.player_not_synced') }}</p>@endif
                </form>
            @endif
            @if ($player->status->canTransitionTo(\App\Enums\PlayerStatus::CORRECTION_REQUIRED))
                <form method="POST" action="{{ route('admin.players.correction', $player) }}" class="card card-pad space-y-2">@csrf
                    <label class="label" for="note">{{ __('admin.request_correction') }}</label>
                    <textarea class="textarea" id="note" name="note" rows="3" required minlength="5"></textarea>
                    <button class="btn btn-ghost w-full">{{ __('admin.send_correction') }}</button></form>
            @endif
            @if ($player->status->canTransitionTo(\App\Enums\PlayerStatus::REJECTED))
                <form method="POST" action="{{ route('admin.players.reject', $player) }}" class="card card-pad space-y-2" data-confirm="{{ __('admin.confirm_reject') }}">@csrf
                    <label class="label" for="reason">{{ __('admin.reject_reason') }}</label>
                    <textarea class="textarea" id="reason" name="reason" rows="3" required minlength="5"></textarea>
                    <button class="btn btn-danger w-full">{{ __('admin.reject') }}</button></form>
            @endif
        </aside>
    </div>
</x-layouts.portal>
