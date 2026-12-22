@if (\App\Services\Security\Turnstile::enabled())
    <div class="field">
        <div class="cf-turnstile" data-sitekey="{{ \App\Services\Security\Turnstile::siteKey() }}" data-theme="auto" data-size="flexible" data-language="auto"></div>
        <x-error for="turnstile" />
    </div>
    @once
        <script src="{{ \App\Services\Security\Turnstile::SCRIPT }}" nonce="{{ request()->attributes->get('csp_nonce') }}" async defer></script>
    @endonce
@endif
