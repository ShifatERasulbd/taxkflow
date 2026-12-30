{{--
    The small moving picture at the top of a card in the website's Features section (landing.blade.php), e.g.
    <x-landing.feature-visual name="board" class="h-40" />. Decorative and made-up example content.
    The motion is in resources/css/landing.css (.lp-anim and friends): --p is a picture's loop length, --d when a part
    starts. Each part's resting style is the still picture shown to people who ask for less motion.
--}}
@props(['name'])

@php
    $loops = ['board' => 9, 'projects' => 8, 'calendar' => 6, 'recurring' => 6, 'split' => 7, 'updates' => 7, 'online' => 6, 'chat' => 8];
    $avatar = 'flex shrink-0 items-center justify-center rounded-full font-bold text-white';
@endphp

<div {{ $attributes->merge(['class' => 'relative overflow-hidden rounded-2xl bg-gradient-to-br from-[#f6f3ff] via-white to-[#fcf3ff] ring-1 ring-violet-100']) }}
    style="--p: {{ $loops[$name] ?? 6 }}s" aria-hidden="true">
    @switch($name)
        @case('board')
            {{-- A task board: "Spring campaign" moves from Pending to In progress to Completed --}}
            <div class="absolute inset-0 flex flex-col p-3 sm:p-4">
                <div class="flex items-center justify-between pb-3">
                    <div>
                        <p class="text-sm font-bold text-[#0f0a2e]">My Tasks</p>
                        <p class="text-[11px] text-slate-500">This week</p>
                    </div>
                    <div class="flex -space-x-1.5">
                        @foreach (['SR' => 'from-violet-500 to-indigo-700', 'OF' => 'from-sky-500 to-violet-600', 'NI' => 'from-fuchsia-500 to-violet-600', 'AK' => 'from-emerald-500 to-teal-600'] as $who => $gradient)
                            <span class="{{ $avatar }} size-6 bg-gradient-to-br {{ $gradient }} text-[9px] ring-2 ring-white">{{ $who }}</span>
                        @endforeach
                    </div>
                </div>
                <div class="relative flex-1">
                    <div class="grid h-full grid-cols-3 gap-2">
                        @foreach ([
                            ['Pending', 'bg-amber-400', [['Purchasing', 'bg-amber-50 text-amber-700', 'Review quotes', 'NI', 'from-fuchsia-500 to-violet-600'], ['Sales', 'bg-sky-50 text-sky-700', 'Monthly report', 'OF', 'from-sky-500 to-violet-600']]],
                            ['In progress', 'bg-violet-500', [['HR', 'bg-emerald-50 text-emerald-700', 'Two new hires', 'AK', 'from-emerald-500 to-teal-600'], ['Accounts', 'bg-violet-50 text-violet-700', 'Price list', 'NI', 'from-fuchsia-500 to-violet-600']]],
                            ['Completed', 'bg-emerald-500', [['Sales', 'bg-sky-50 text-sky-700', 'Client deck', 'SR', 'from-violet-500 to-indigo-700'], ['Design', 'bg-fuchsia-50 text-fuchsia-700', 'New logo', 'AK', 'from-emerald-500 to-teal-600']]],
                        ] as [$column, $dot, $cards])
                            <div class="min-w-0 rounded-xl bg-white/70 p-2 ring-1 ring-violet-100/80">
                                <p class="flex h-5 items-center gap-1.5 truncate text-[9px] font-bold uppercase tracking-wider text-slate-500 sm:text-[10px]">
                                    <span class="size-1.5 shrink-0 rounded-full {{ $dot }}"></span>{{ $column }}
                                </p>
                                @foreach ($cards as $row => [$tag, $tagClass, $title, $who, $gradient])
                                    {{-- The second row stays free for the card that moves; the third fits on large screens only --}}
                                    {{-- On a phone a column is narrow: no avatar, and the title may take two lines --}}
                                    <div @class(['h-16 flex-col rounded-lg bg-white p-1.5 shadow-sm ring-1 ring-slate-100 sm:p-2', 'mt-2 flex' => $row === 0, 'mt-[5rem] hidden lg:flex' => $row === 1])>
                                        <div class="flex items-center justify-between gap-1">
                                            <span class="truncate rounded-full px-1.5 py-px text-[9px] font-semibold {{ $tagClass }}">{{ $tag }}</span>
                                            <span class="{{ $avatar }} hidden size-4 bg-gradient-to-br {{ $gradient }} text-[7px] sm:flex">{{ $who }}</span>
                                        </div>
                                        <p @class(['mt-1 line-clamp-2 text-[11px] font-semibold leading-tight sm:mt-1.5', 'text-slate-400 line-through' => $column === 'Completed', 'text-[#0f0a2e]' => $column !== 'Completed'])>{{ $title }}</p>
                                    </div>
                                @endforeach
                            </div>
                        @endforeach
                    </div>

                    {{-- The card that moves: sits in the second row of a column --}}
                    <div class="lp-kb-mover lp-anim lp-kb-move absolute top-[6.75rem] px-2">
                        <div class="relative flex h-16 flex-col rounded-lg bg-white p-1.5 shadow-lg shadow-violet-900/15 ring-2 ring-violet-400 sm:p-2">
                            <span class="self-start truncate rounded-full bg-fuchsia-50 px-1.5 py-px text-[9px] font-semibold text-fuchsia-700">Marketing</span>
                            <p class="mt-1 line-clamp-2 text-[11px] font-semibold leading-tight text-[#0f0a2e] sm:mt-1.5">Spring campaign</p>
                            <div class="mt-auto h-1 shrink-0 overflow-hidden rounded-full bg-violet-100">
                                <div class="lp-kb-fill lp-anim h-full rounded-full bg-gradient-to-r from-violet-500 to-fuchsia-500"></div>
                            </div>
                            <span class="lp-kb-done lp-anim absolute -right-2 -top-2 flex size-5 items-center justify-center rounded-full bg-emerald-500 text-white shadow ring-2 ring-white">
                                <x-icon name="check" class="size-3" />
                            </span>
                        </div>
                    </div>
                </div>

                {{-- Large screens: the week's tally, which goes up by one as the card lands in Completed --}}
                <div class="mt-3 hidden items-center gap-3 rounded-xl bg-white/80 px-3 py-2.5 ring-1 ring-violet-100/80 lg:flex">
                    <span class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-emerald-50 text-emerald-600 ring-1 ring-emerald-100">
                        <x-icon name="circle-check" class="size-4" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-baseline justify-between text-[11px]">
                            <span class="font-semibold text-[#0f0a2e]">Done this week</span>
                            <span class="font-medium text-slate-400">
                                <span class="inline-grid font-bold text-[#0f0a2e]">
                                    <span class="lp-kb-was lp-anim col-start-1 row-start-1">8</span>
                                    <span class="lp-kb-now lp-anim col-start-1 row-start-1">9</span>
                                </span>
                                of 14
                            </span>
                        </div>
                        <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-emerald-50">
                            <div class="lp-kb-week lp-anim h-full rounded-full bg-gradient-to-r from-emerald-400 to-emerald-500" style="width: 64%"></div>
                        </div>
                    </div>
                </div>
            </div>
            @break

        @case('projects')
            {{-- A project's milestones, lit one by one as the line fills --}}
            <div class="absolute inset-0 flex flex-col justify-center px-5 sm:px-8">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <p class="text-sm font-bold text-[#0f0a2e]">Website relaunch</p>
                        <p class="text-[11px] text-slate-500">Project · Marketing</p>
                    </div>
                    <span class="inline-flex items-center gap-1 rounded-full bg-violet-50 px-2.5 py-1 text-[11px] font-semibold text-violet-700 ring-1 ring-violet-100">
                        <x-icon name="milestone" class="size-3.5" /> 4 milestones
                    </span>
                </div>
                <div class="relative mt-6 h-14">
                    @foreach (['base', 'lit'] as $layer)
                        <div @class(['absolute inset-0', 'lp-ms-lit lp-anim' => $layer === 'lit'])>
                            <div @class(['absolute left-2.5 right-2.5 top-2 h-1 rounded-full', 'bg-violet-100' => $layer === 'base', 'bg-gradient-to-r from-violet-500 via-fuchsia-500 to-violet-600' => $layer === 'lit'])></div>
                            @foreach (['Plan', 'Design', 'Build', 'Launch'] as $i => $milestone)
                                <div class="absolute top-0 flex -translate-x-1/2 flex-col items-center" style="left: calc(.625rem + (100% - 1.25rem) * {{ $i / 3 }})">
                                    <span @class([
                                        'flex size-5 items-center justify-center rounded-full',
                                        'bg-white ring-2 ring-violet-200' => $layer === 'base',
                                        'bg-gradient-to-br from-violet-600 to-indigo-700 text-white shadow-md shadow-violet-600/40 ring-2 ring-white' => $layer === 'lit',
                                    ])>
                                        @if ($layer === 'lit') <x-icon name="check" class="size-3" /> @endif
                                    </span>
                                    <span @class(['mt-2 text-[11px] font-semibold', 'text-slate-400' => $layer === 'base', 'text-violet-700' => $layer === 'lit'])>{{ $milestone }}</span>
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>
            @break

        @case('calendar')
            {{-- A month with the day's tasks popping in --}}
            @php $events = [3 => 'bg-violet-500', 8 => 'bg-amber-400', 12 => 'bg-fuchsia-500', 16 => 'bg-sky-500', 19 => 'bg-emerald-500', 24 => 'bg-violet-500', 26 => 'bg-amber-400']; @endphp
            <div class="absolute inset-0 flex flex-col p-3">
                <div class="flex items-center justify-between text-xs font-bold text-[#0f0a2e]">
                    December <span class="flex gap-2 text-slate-400"><span>‹</span><span>›</span></span>
                </div>
                <div class="mt-1.5 grid grid-cols-7 text-center text-[9px] font-semibold text-slate-400">
                    @foreach (['M', 'T', 'W', 'T', 'F', 'S', 'S'] as $day) <span>{{ $day }}</span> @endforeach
                </div>
                <div class="mt-1 grid flex-1 grid-cols-7 grid-rows-4 gap-1">
                    @for ($day = 1; $day <= 28; $day++)
                        <span @class([
                            'relative flex items-start justify-center rounded-md pt-1 text-[9px] font-medium leading-none',
                            'lp-ring lp-anim bg-violet-600 font-bold text-white' => $day === 12,
                            'bg-white text-slate-500 ring-1 ring-slate-100' => $day !== 12,
                        ])>
                            {{ $day }}
                            @isset($events[$day])
                                <span class="lp-pop lp-anim absolute bottom-[3px] left-1/2 size-1 -translate-x-1/2 rounded-full {{ $day === 12 ? 'bg-white' : $events[$day] }}" style="--d: {{ array_search($day, array_keys($events)) * 0.35 }}s"></span>
                            @endisset
                        </span>
                    @endfor
                </div>
            </div>
            @break

        @case('recurring')
            {{-- A task that repeats every Monday, Wednesday and Friday --}}
            <div class="absolute inset-0 flex flex-col items-center justify-center gap-3.5 px-3">
                <div class="flex items-center gap-2 text-sm font-bold text-[#0f0a2e]">
                    <span class="flex size-8 items-center justify-center rounded-full bg-gradient-to-br from-violet-600 to-indigo-700 text-white shadow-md shadow-violet-600/40">
                        <x-icon name="repeat" class="lp-spin lp-anim size-4" />
                    </span>
                    Weekly report
                </div>
                {{-- Between lg and xl the cards are at their narrowest: smaller days --}}
                <div class="flex gap-1 lg:gap-0.5 xl:gap-1">
                    @foreach (['M', 'T', 'W', 'T', 'F', 'S', 'S'] as $i => $day)
                        <span class="relative flex size-7 items-center justify-center rounded-full bg-white text-[11px] font-semibold text-slate-400 ring-1 ring-slate-200 lg:size-[22px] lg:text-[10px] xl:size-7 xl:text-[11px]">
                            {{ $day }}
                            @if (in_array($i, [0, 2, 4], true))
                                <span class="lp-pop lp-anim absolute inset-0 flex items-center justify-center rounded-full bg-gradient-to-br from-violet-600 to-indigo-700 text-white shadow-md shadow-violet-600/40" style="--d: {{ $i * 0.3 }}s">{{ $day }}</span>
                            @endif
                        </span>
                    @endforeach
                </div>
                <p class="rounded-full bg-violet-50 px-2.5 py-0.5 text-[11px] font-semibold text-violet-700 ring-1 ring-violet-100">Every Mon, Wed and Fri</p>
            </div>
            @break

        @case('split')
            {{-- One task broken into three, shared out to three people --}}
            <div class="absolute inset-0 flex flex-col justify-center px-3">
                <div class="mx-auto flex items-center gap-1.5 rounded-full bg-gradient-to-r from-violet-600 to-indigo-700 px-3 py-1.5 text-[11px] font-semibold text-white shadow-md shadow-violet-600/30">
                    <x-icon name="split" class="size-3.5" /> Launch event
                </div>
                <div class="relative h-7">
                    <span class="lp-grow-y lp-anim absolute left-1/2 top-0 h-3.5 w-0.5 -translate-x-1/2 bg-violet-300" style="--d: .2s"></span>
                    <span class="lp-grow-x lp-anim absolute left-[16.66%] right-[16.66%] top-3.5 h-0.5 bg-violet-300" style="--d: .45s"></span>
                    @foreach (['16.66%', '50%', '83.33%'] as $left)
                        <span class="lp-grow-y lp-anim absolute top-3.5 h-3.5 w-0.5 -translate-x-1/2 bg-violet-300" style="left: {{ $left }}; --d: .7s"></span>
                    @endforeach
                </div>
                <div class="grid grid-cols-3 gap-1.5">
                    @foreach ([['Venue', 'NI', 'from-fuchsia-500 to-violet-600'], ['Invites', 'OF', 'from-sky-500 to-violet-600'], ['Slides', 'AK', 'from-emerald-500 to-teal-600']] as $i => [$step, $who, $gradient])
                        <span class="lp-pop lp-anim flex min-w-0 items-center justify-center gap-1 rounded-full bg-white py-1 pl-1 pr-2 text-[10px] lg:pl-2 xl:pl-1 font-semibold text-[#0f0a2e] shadow-sm ring-1 ring-violet-100" style="--d: {{ 0.95 + $i * 0.2 }}s">
                            {{-- No room for the avatar between lg and xl --}}
                            <span class="{{ $avatar }} size-4 bg-gradient-to-br {{ $gradient }} text-[7px] lg:hidden xl:flex">{{ $who }}</span>
                            <span class="truncate">{{ $step }}</span>
                        </span>
                    @endforeach
                </div>
            </div>
            @break

        @case('updates')
            {{-- The work-update prompt: an answer typed and sent --}}
            <div class="absolute inset-0 flex flex-col justify-center px-3">
                <div class="rounded-xl bg-white p-3 shadow-sm ring-1 ring-violet-100">
                    <p class="flex items-center gap-1.5 text-[10px] font-semibold text-violet-700"><x-icon name="timer" class="size-3.5" /> Work update due</p>
                    <p class="mt-1 text-xs font-bold text-[#0f0a2e]">What have you been working on?</p>
                    <div class="mt-2 flex h-7 items-center overflow-hidden rounded-lg px-2 text-[11px] text-slate-700 ring-1 ring-violet-200">
                        <span class="relative inline-block whitespace-nowrap">
                            <span class="lp-type lp-anim inline-block">Sent the report to Omar</span>
                            <span class="lp-caret lp-anim absolute inset-y-0 w-px bg-violet-600"></span>
                        </span>
                    </div>
                    <div class="mt-2 flex items-center justify-end gap-1.5">
                        <span class="lp-sent lp-anim inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-semibold text-emerald-700">
                            <x-icon name="circle-check" class="size-3" /> Sent
                        </span>
                        <span class="lp-press lp-anim rounded-full bg-gradient-to-r from-violet-600 to-indigo-700 px-3 py-1 text-[10px] font-semibold text-white">Send</span>
                    </div>
                </div>
            </div>
            @break

        @case('online')
            {{-- A person's time online, day by day --}}
            <div class="absolute inset-0 flex flex-col px-4 pb-2.5 pt-3.5">
                <div class="flex items-baseline justify-between">
                    <p class="text-lg font-bold tracking-tight text-[#0f0a2e]">6h 40m</p>
                    <p class="text-[11px] text-slate-500">Sara · today</p>
                </div>
                <div class="mt-2 flex flex-1 items-end gap-1.5">
                    @foreach ([['M', 58], ['T', 80], ['W', 50], ['T', 72], ['F', 92], ['S', 18], ['S', 10]] as $i => [$day, $height])
                        <div class="flex h-full flex-1 flex-col items-center justify-end gap-1">
                            <span @class([
                                'lp-bar lp-anim block w-full rounded-t-md',
                                'bg-gradient-to-t from-violet-700 to-fuchsia-500 shadow-md shadow-violet-600/30' => $i === 4,
                                'bg-violet-200' => $i !== 4,
                            ]) style="height: {{ $height }}%; --d: {{ $i * 0.1 }}s"></span>
                            <span @class(['text-[9px] font-semibold', 'text-violet-700' => $i === 4, 'text-slate-400' => $i !== 4])>{{ $day }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
            @break

        @case('chat')
            {{-- A group chat: a question, the answer, a reaction, and someone typing --}}
            <div class="absolute inset-0 flex flex-col justify-center gap-2 px-3">
                <div class="lp-chat-1 lp-anim max-w-[85%] self-start rounded-2xl rounded-tl-sm bg-white px-3 py-1.5 text-[11px] text-slate-700 shadow-sm ring-1 ring-slate-100">
                    <b class="block text-[9px] text-violet-700">Omar</b>Is the client report ready?
                </div>
                <div class="lp-chat-2 lp-anim relative max-w-[85%] self-end rounded-2xl rounded-tr-sm bg-gradient-to-br from-violet-600 to-indigo-700 px-3 py-1.5 text-[11px] text-white shadow-md shadow-violet-600/30">
                    Yes, sending it now!
                    <span class="lp-chat-3 lp-anim absolute -bottom-2.5 -left-2 whitespace-nowrap rounded-full bg-white px-1.5 py-px text-[10px] font-semibold text-slate-600 shadow ring-1 ring-slate-100">👍 2</span>
                </div>
                <div class="lp-chat-4 lp-anim mt-1 flex items-center gap-1 self-start rounded-2xl rounded-tl-sm bg-white px-3 py-2 shadow-sm ring-1 ring-slate-100">
                    @foreach ([0, 0.15, 0.3] as $delay)
                        <span class="lp-dots lp-anim size-1.5 rounded-full bg-violet-400" style="--d: {{ $delay }}s"></span>
                    @endforeach
                </div>
            </div>
            @break
    @endswitch
</div>
