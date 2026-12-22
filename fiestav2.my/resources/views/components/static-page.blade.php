{{-- Shared shell for text pages. --}}
<x-layouts.public :title="$heading">
    <article class="container-ff max-w-4xl py-10">
        <h1 class="text-5xl font-extrabold mb-6">{{ $heading }}</h1>
        <div class="space-y-4 leading-relaxed">{{ $slot }}</div>
    </article>
</x-layouts.public>
