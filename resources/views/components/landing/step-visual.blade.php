{{--
    The small picture in a step of the website's "How it works" section (landing.blade.php), e.g.
    <x-landing.step-visual name="register" />. Decorative and made-up example content.
    It plays once each time its step lights up (landing.js, landing.css: .lp-sv-* and friends); --d is when a part
    starts. Each part's resting style is the finished picture, shown when the step is not lit, to people who ask for
    less motion, and without JavaScript.
--}}
@props(['name'])

@php
    $avatar = 'flex size-5 shrink-0 items-center justify-center rounded-full bg-gradient-to-br text-[8px] font-bold text-white';
    $row = 'flex h-7 items-center gap-2 rounded-lg bg-white/[0.05] px-2 ring-1 ring-inset ring-white/10';
@endphp

<div {{ $attributes->merge(['class' => 'relative flex min-h-40 flex-col justify-center overflow-hidden rounded-2xl bg-[#0d0820]/80 p-3.5 shadow-[inset_0_1px_0_rgb(255_255_255/0.06)] ring-1 ring-inset ring-white/10']) }} aria-hidden="true">
    @switch($name)
        @case('register')
            {{-- The company's name is typed, "Create company" is pressed, and its owner becomes the admin --}}
            <p class="text-[11px] font-semibold text-white">Create your company</p>
            <p class="mt-2 text-[10px] font-semibold uppercase tracking-wider text-violet-200/60">Company name</p>
            <div class="mt-1.5 flex h-9 items-center gap-2 rounded-lg bg-white/[0.06] px-3 ring-1 ring-inset ring-violet-400/40">
                <x-icon name="building-2" class="size-3.5 text-violet-300" />
                <span class="relative text-[13px] font-semibold text-white">
                    <span class="lp-sv-type inline-block whitespace-nowrap" style="--d: .35s">Oakridge Studio</span>
                    <span class="lp-sv-caret absolute inset-y-0.5 w-px bg-violet-300" style="--d: .35s"></span>
                </span>
            </div>
            <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
                <span class="lp-sv-press inline-flex h-8 items-center gap-1.5 rounded-lg bg-gradient-to-r from-violet-500 to-fuchsia-500 px-3 text-[11px] font-semibold text-white shadow-lg shadow-violet-950/50" style="--d: 1.85s">
                    Create company <x-icon name="arrow-right" class="size-3" />
                </span>
                <span class="lp-sv-pop inline-flex h-8 items-center gap-1.5 rounded-full bg-emerald-400/15 px-2.5 text-[11px] font-semibold text-emerald-300 ring-1 ring-inset ring-emerald-400/30" style="--d: 2.35s">
                    <x-icon name="shield-check" class="size-3.5" /> Admin
                </span>
            </div>
            @break

        @case('team')
            {{-- Three people are added on My Team, and each one's login details go out by email --}}
            <div class="flex items-center justify-between">
                <p class="text-[11px] font-semibold text-white">My Team</p>
                <span class="lp-sv-press inline-flex items-center gap-1 rounded-md bg-violet-500/20 px-1.5 py-0.5 text-[10px] font-semibold text-violet-200 ring-1 ring-inset ring-violet-400/30" style="--d: .05s; --n: 3">
                    <x-icon name="user-plus" class="size-3" /> Add
                </span>
            </div>
            <ul class="mt-2 space-y-1.5">
                @foreach ([
                    ['OF', 'Omar F.', 'Sales', 'from-sky-500 to-violet-600'],
                    ['NI', 'Nina I.', 'Design', 'from-fuchsia-500 to-violet-600'],
                    ['AK', 'Arif K.', 'HR', 'from-emerald-500 to-teal-600'],
                ] as $index => [$initials, $person, $department, $gradient])
                    <li class="lp-sv-rise {{ $row }}" style="--d: {{ 0.3 + $index * 0.8 }}s">
                        <span class="{{ $avatar }} {{ $gradient }}">{{ $initials }}</span>
                        <span class="min-w-0 flex-1 truncate text-[11px] font-semibold text-white">{{ $person }}</span>
                        <span class="rounded-full bg-white/10 px-1.5 py-px text-[9px] font-semibold text-violet-200">{{ $department }}</span>
                        <span class="lp-sv-pop inline-flex items-center gap-1 text-[10px] font-semibold text-emerald-300" style="--d: {{ 0.75 + $index * 0.8 }}s">
                            <x-icon name="mail" class="size-3" /> Sent
                        </span>
                    </li>
                @endforeach
            </ul>
            @break

        @case('plan')
            {{-- A project fills up, a task goes from Pending to Done, and the team shows as online --}}
            <div class="flex items-center justify-between">
                <p class="text-[11px] font-semibold text-white">Spring launch</p>
                <p class="text-[10px] font-semibold text-violet-200"><span class="lp-sv-count" style="--d: .2s"></span>%</p>
            </div>
            <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-white/10">
                <div class="lp-sv-fill h-full w-3/4 rounded-full bg-gradient-to-r from-violet-400 to-fuchsia-400" style="--d: .2s"></div>
            </div>
            <ul class="mt-3 space-y-1.5">
                <li class="lp-sv-rise {{ $row }}" style="--d: .5s">
                    <span class="{{ $avatar }} from-violet-500 to-indigo-700">SR</span>
                    <span class="min-w-0 flex-1 truncate text-[11px] font-semibold text-white">Review quotes</span>
                    <span class="inline-grid">
                        <span class="lp-sv-out col-start-1 row-start-1 inline-flex items-center justify-center rounded-full bg-amber-400/15 px-1.5 py-px text-[9px] font-semibold text-amber-300" style="--d: 1.9s">Pending</span>
                        <span class="lp-sv-pop col-start-1 row-start-1 inline-flex items-center justify-center gap-0.5 rounded-full bg-emerald-400/15 px-1.5 py-px text-[9px] font-semibold text-emerald-300" style="--d: 2.05s">
                            <x-icon name="check" class="size-2.5" /> Done
                        </span>
                    </span>
                </li>
                <li class="lp-sv-rise {{ $row }}" style="--d: .75s">
                    <span class="{{ $avatar }} from-fuchsia-500 to-violet-600">NI</span>
                    <span class="min-w-0 flex-1 truncate text-[11px] font-semibold text-white">Price list</span>
                    <span class="rounded-full bg-violet-400/15 px-1.5 py-px text-[9px] font-semibold text-violet-200">In progress</span>
                </li>
            </ul>
            <div class="lp-sv-rise mt-2.5 flex items-center justify-between text-[10px] text-violet-200/70" style="--d: 1.1s">
                <span class="flex items-center gap-1.5">
                    <span class="relative flex size-2">
                        <span class="lp-sv-ping absolute inset-0 rounded-full bg-emerald-400"></span>
                        <span class="relative size-2 rounded-full bg-emerald-400"></span>
                    </span>
                    6 online now
                </span>
                <span class="flex h-4 items-end gap-0.5">
                    @foreach ([40, 65, 50, 80, 60, 95, 75] as $index => $height)
                        <span class="lp-sv-grow w-1 rounded-sm bg-gradient-to-t from-violet-500 to-fuchsia-400" style="height: {{ $height }}%; --d: {{ 1.25 + $index * 0.08 }}s"></span>
                    @endforeach
                </span>
            </div>
            @break
    @endswitch
</div>
