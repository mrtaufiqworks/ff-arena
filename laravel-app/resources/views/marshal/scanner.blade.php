<x-layouts.portal :title="__('checkin.scanner')">
    @vite('resources/js/scanner.js')
    <div class="mx-auto max-w-xl space-y-4" id="scanner-app"
         data-scan-url="{{ route('marshal.scan') }}" data-confirm-url="{{ route('marshal.confirm') }}"
         data-t-confirm="{{ __('checkin.confirm_identity') }}" data-t-reject="{{ __('checkin.reject_identity') }}"
         data-t-camera-denied="{{ __('checkin.camera_denied') }}" data-t-no-camera="{{ __('checkin.no_camera') }}"
         data-t-network="{{ __('checkin.network_error') }}" data-t-https="{{ __('checkin.https_required') }}"
         data-t-rejected="{{ __('checkin.identity_rejected') }}"
         data-l-name="{{ __('fields.full_name') }}" data-l-team="{{ __('nav.teams') }}" data-l-school="{{ __('fields.school') }}"
         data-l-category="{{ __('fields.category') }}" data-l-birth="{{ __('cards.birth_year') }}" data-l-home="{{ __('cards.home') }}" data-l-away="{{ __('cards.away') }}" data-l-status="{{ __('fields.status') }}">
        <h1 class="text-3xl font-bold">{{ __('checkin.scanner') }}</h1>
        @if (! $session)
            <div class="alert alert-warn">{{ __('checkin.no_session') }}</div>
        @else
            <p class="muted text-sm">{{ __('checkin.session') }}: <strong>{{ $session->name }}</strong></p>
        @endif

        <div class="card overflow-hidden">
            <div class="relative bg-black aspect-square sm:aspect-video">
                <video id="scan-video" class="h-full w-full object-cover" playsinline muted aria-label="{{ __('checkin.camera_view') }}"></video>
                <div class="pointer-events-none absolute inset-[15%] border-4 border-white/70 rounded-lg" aria-hidden="true"></div>
            </div>
            <div class="card-pad flex flex-wrap gap-2">
                <button type="button" id="scan-start" class="btn btn-primary flex-1">{{ __('checkin.start_camera') }}</button>
                <button type="button" id="scan-stop" class="btn btn-ghost flex-1" disabled>{{ __('checkin.stop_camera') }}</button>
                <label class="sr-only" for="scan-camera">{{ __('checkin.camera') }}</label>
                <select id="scan-camera" class="select w-full" hidden></select>
            </div>
        </div>

        <div id="scan-status" class="text-center text-sm muted" role="status" aria-live="polite">{{ __('checkin.ready') }}</div>
        <div id="scan-result" aria-live="assertive"></div>

        <details class="card card-pad">
            <summary class="cursor-pointer font-semibold">{{ __('checkin.manual_entry') }}</summary>
            <form id="manual-form" class="mt-3 flex gap-2">
                <label class="sr-only" for="manual-credential">{{ __('checkin.credential') }}</label>
                <input id="manual-credential" class="input font-mono" autocomplete="off" placeholder="FFQ1-…" maxlength="120" required>
                <button class="btn btn-primary">{{ __('checkin.check') }}</button>
            </form>
            <p class="hint mt-2">{{ __('checkin.manual_hint') }}</p>
        </details>
    </div>
</x-layouts.portal>
