@props(['title' => null])
<x-layouts.base :title="$title" robots="noindex">
    <x-band />
    <div class="container-ff flex items-center justify-between py-4"><x-logo /><x-prefs /></div>
    <main id="main" class="container-ff grid place-items-center pb-16">
        <div class="w-full max-w-md space-y-4">
            <x-flash />
            <div class="card card-pad">{{ $slot }}</div>
        </div>
    </main>
</x-layouts.base>
