{{--
    The TaxkFlow logo: its mark (public/images/brand/taxkflow-mark.svg, made by tools/brand/build.mjs) and the name,
    "Taxk" plain and "Flow" in a gradient. <x-brand /> on light backgrounds, <x-brand dark /> on dark ones;
    mark and name size the two, e.g. <x-brand mark="size-9" name="text-base" />.
--}}
@props(['dark' => false, 'mark' => 'size-10', 'name' => 'text-lg'])

<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-3']) }}>
    <img src="{{ asset('images/brand/taxkflow-mark.svg') }}" alt="" width="40" height="40" class="{{ $mark }} shrink-0 drop-shadow-[0_6px_14px_rgb(109_40_217/0.3)]">
    <span @class(['whitespace-nowrap font-bold tracking-tight', $name, 'text-white' => $dark, 'text-[#0f0a2e]' => ! $dark])>Taxk<span @class([
        'bg-gradient-to-r bg-clip-text text-transparent',
        'from-violet-300 to-fuchsia-300' => $dark,
        'from-violet-600 to-fuchsia-600' => ! $dark,
    ])>Flow</span></span>
</span>
