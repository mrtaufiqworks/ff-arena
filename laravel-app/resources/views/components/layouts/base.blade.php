@php
    $themePref = auth()->user()?->theme ?? request()->cookie('ff_theme', 'system');
    $themePref = in_array($themePref, ['light', 'dark', 'system'], true) ? $themePref : 'system';
    $blockInspect = (bool) (app(\App\Services\CurrentTournament::class)->get()?->setting('block_inspect') ?? false);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ $themePref }}" class="{{ $themePref === 'dark' ? 'dark' : '' }}"@if ($blockInspect) data-no-inspect="1"@endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="color-scheme" content="light dark">
    <meta name="robots" content="{{ $robots ?? 'index,follow' }}">
    <title>{{ isset($title) ? $title.' · ' : '' }}FF ARENA</title>
    <meta name="theme-color" content="#141414">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" type="image/png" href="/favicon.png">
    <link rel="apple-touch-icon" href="/icons/icon-180.png">
    <script nonce="{{ $cspNonce }}">(function(){var d=document.documentElement,p=d.dataset.theme;if(p==='dark'||(p==='system'&&window.matchMedia('(prefers-color-scheme: dark)').matches)){d.classList.add('dark')}})();</script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen antialiased" data-clear-caches="{{ session('clear_caches') ? '1' : '0' }}">
    <a href="#main" class="skip-link">{{ __('app.skip_to_content') }}</a>
    {{ $slot }}
</body>
</html>
