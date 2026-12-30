{{-- A Lucide icon by name (App\Support\LucideIcons), e.g. <x-icon name="list-checks" class="size-5" />. Decorative: hidden from screen readers. --}}
@props(['name'])

<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false" {{ $attributes->merge(['class' => 'size-5 shrink-0']) }}>
    @foreach (\App\Support\LucideIcons::ICONS[$name] ?? [] as [$element, $shape])
        <{{ $element }} @foreach ($shape as $attribute => $value) {{ $attribute }}="{{ $value }}" @endforeach />
    @endforeach
</svg>
