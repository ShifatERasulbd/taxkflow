{{--
    The website on "/": what the app does, for visitors, with links to /register and /login (the React app).
    A plain Blade page: Tailwind from app.css, a little script in resources/js/landing.js, icons from <x-icon>.
    Signed-in visitors get "Open dashboard" in place of the sign-up buttons.
--}}
@php
    $appName = config('app.name', 'TaxkFlow');

    $btnPrimary = 'inline-flex items-center justify-center gap-2 rounded-full bg-gradient-to-r from-violet-600 to-indigo-700 px-6 py-3 text-sm font-semibold text-white shadow-lg shadow-violet-600/30 transition duration-300 hover:-translate-y-0.5 hover:shadow-xl hover:shadow-violet-600/40 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-violet-300';
    $btnSecondary = 'inline-flex items-center justify-center gap-2 rounded-full border border-violet-200 bg-white px-6 py-3 text-sm font-semibold text-violet-700 shadow-sm transition duration-300 hover:-translate-y-0.5 hover:border-violet-400 hover:bg-violet-50 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-violet-200';

    $nav = [
        '#tour' => 'Tour',
        '#features' => 'Features',
        '#how-it-works' => 'How it works',
        '#control' => 'Roles & access',
        '#ai' => 'AI tools',
        '#pricing' => 'Pricing',
        '#faq' => 'FAQ',
    ];

    // The Pricing section is hidden for the time being: set this to true to show it, and its menu links, again
    $showPricing = false;
    if (! $showPricing) {
        unset($nav['#pricing']);
    }

    // The task board in the hero picture (made-up example tasks)
    $board = [
        ['title' => 'Pending', 'dot' => 'bg-amber-400', 'cards' => [
            ['tag' => 'Sales', 'tagClass' => 'bg-sky-50 text-sky-700', 'title' => 'Prepare the monthly sales report', 'meta' => 'Due Mon', 'who' => 'SR'],
            ['tag' => 'Purchasing', 'tagClass' => 'bg-amber-50 text-amber-700', 'title' => 'Review supplier quotes', 'meta' => 'Due Wed', 'who' => 'NA'],
        ]],
        ['title' => 'In progress', 'dot' => 'bg-violet-500', 'cards' => [
            // 'live': the card the hero's little story plays on (Arif's pointer finishes it)
            ['tag' => 'Marketing', 'tagClass' => 'bg-fuchsia-50 text-fuchsia-700', 'title' => 'Plan the product launch', 'meta' => 'Due Fri', 'who' => 'AK', 'progress' => 60, 'live' => true],
            ['tag' => 'HR', 'tagClass' => 'bg-emerald-50 text-emerald-700', 'title' => 'Onboard two new hires', 'meta' => 'Due Thu', 'who' => 'MR', 'progress' => 35],
        ]],
        ['title' => 'Completed', 'dot' => 'bg-emerald-500', 'cards' => [
            ['tag' => 'Sales', 'tagClass' => 'bg-sky-50 text-sky-700', 'title' => 'Client presentation', 'meta' => 'Done', 'who' => 'SR', 'done' => true],
            ['tag' => 'Accounts', 'tagClass' => 'bg-violet-50 text-violet-700', 'title' => 'Update the price list', 'meta' => 'Done', 'who' => 'NA', 'done' => true],
        ]],
    ];

    // The people and things circling the hero picture: [angle on the circle, initials or icon, gradient]
    $heroOrbit = [
        [20, 'SR', 'from-violet-500 to-indigo-700'],
        [92, 'icon:circle-check', 'from-emerald-400 to-teal-600'],
        [164, 'NA', 'from-fuchsia-500 to-violet-600'],
        [236, 'icon:messages-square', 'from-sky-400 to-violet-600'],
        [308, 'MR', 'from-amber-400 to-rose-500'],
    ];

    // The band of features that runs along the bottom of the hero
    $heroMarquee = [
        ['list-checks', 'My Tasks'], ['folder-kanban', 'Projects'], ['calendar-days', 'Calendar'], ['repeat', 'Recurring tasks'],
        ['split', 'Sub-tasks'], ['timer', 'Work updates'], ['clock', 'Online time'], ['messages-square', 'Team chat'],
        ['shield-check', 'Roles & access'], ['layers', 'Departments'], ['wand-sparkles', 'Writing help'], ['bot', 'AI Assistant'],
        ['mail', 'Login details by email'],
    ];

    // A tour video file's address, with its date so browsers fetch it again after a new render
    $tourFile = fn (string $file) => asset("videos/{$file}").'?v='.(@filemtime(public_path("videos/{$file}")) ?: 0);

    // The parts of the tour video: where each one starts and ends, in seconds of the video
    // (tools/marketing-video/render.mjs prints them after a render, as the voice-over can change the timing)
    $tourChapters = [
        ['icon' => 'building-2', 'label' => 'Register', 'from' => 5.0, 'to' => 10.3],
        ['icon' => 'user-plus', 'label' => 'Add your team', 'from' => 10.3, 'to' => 15.8],
        ['icon' => 'list-checks', 'label' => 'Assign and track', 'from' => 15.8, 'to' => 22.0],
        ['icon' => 'timer', 'label' => 'Work updates', 'from' => 22.0, 'to' => 28.1],
        ['icon' => 'messages-square', 'label' => 'Team chat', 'from' => 28.1, 'to' => 33.3],
        ['icon' => 'shield-check', 'label' => 'Roles', 'from' => 33.3, 'to' => 37.1],
    ];

    // Each feature's card: 'visual' is its moving picture (<x-landing.feature-visual>), 'card' its place in the grid
    $features = [
        ['icon' => 'list-checks', 'visual' => 'board', 'title' => 'Tasks and your board', 'text' => 'Create tasks for yourself or assign them to others. Everyone moves their work from Pending to In progress to Completed on their own board.',
            'card' => 'md:col-span-2 lg:row-span-2', 'picture' => 'h-64 sm:h-72 lg:h-auto lg:min-h-72 lg:flex-1'],
        ['icon' => 'folder-kanban', 'visual' => 'projects', 'title' => 'Projects and milestones', 'text' => 'Group work into projects, plan each one on its own planning page, and keep an eye on its milestones.',
            'card' => 'md:col-span-2', 'picture' => 'h-40'],
        ['icon' => 'calendar-days', 'visual' => 'calendar', 'title' => 'Calendar', 'text' => "See what's due and what's scheduled, day by day, across all of your tasks."],
        ['icon' => 'repeat', 'visual' => 'recurring', 'title' => 'Recurring tasks', 'text' => 'Daily, weekly on the days you pick, monthly or yearly: repeating work shows up on its own, so nothing slips.'],
        ['icon' => 'split', 'visual' => 'split', 'title' => 'Split into sub-tasks', 'text' => 'Break a big task into smaller steps and share them out across the right people in your team.'],
        ['icon' => 'timer', 'visual' => 'updates', 'title' => 'Work updates', 'text' => 'At the interval your company sets, the app asks each person what they have been working on. No chasing, no status meetings.'],
        ['icon' => 'clock', 'visual' => 'online', 'title' => 'Online time', 'text' => "See each person's time online, day by day, with every login session."],
        ['icon' => 'messages-square', 'visual' => 'chat', 'title' => 'Team chat', 'text' => 'Direct and group chats with the people in your company, with files and reactions.'],
    ];

    // How it works: 'visual' is the step's small moving picture (<x-landing.step-visual>)
    $steps = [
        ['icon' => 'building-2', 'visual' => 'register', 'title' => 'Register your company', 'text' => "Sign up with your company's name. You become its admin straight away."],
        ['icon' => 'user-plus', 'visual' => 'team', 'title' => 'Add your team', 'text' => 'Add people on My Team. Each one gets their login details by email. Put them in departments and give them roles.'],
        ['icon' => 'layout-dashboard', 'visual' => 'plan', 'title' => 'Plan, assign and follow up', 'text' => 'Run projects, hand out tasks, chat, and see work updates and online time for everyone, in one place.'],
    ];

    $controls = [
        ['icon' => 'shield-check', 'title' => 'Roles, page by page', 'text' => 'Decide who can view, create, update or delete on each page. Give each person one or more roles.'],
        ['icon' => 'building-2', 'title' => 'Each company stays separate', 'text' => "People only ever see their own company's colleagues, tasks, projects and chats."],
        ['icon' => 'layers', 'title' => 'Departments', 'text' => 'Organise people into departments, and tag each role with the department it is for.'],
        ['icon' => 'lock', 'title' => 'Nobody gives more than they have', 'text' => "Managers can only hand out access they hold themselves, and no one can lock out the company's owner."],
    ];

    // The role editor in the "Roles & access" picture
    $rolePreview = [
        'Projects' => ['View' => true, 'Create' => true, 'Update' => true, 'Delete' => false],
        'My Tasks' => ['View' => true, 'Update status' => true],
        'Chat' => ['Use' => true, 'Start chats' => true, 'Groups' => true],
        'My Team' => ['View' => true, 'Add' => false, 'Edit' => false, 'Remove' => false],
    ];

    $aiTools = [
        ['icon' => 'wand-sparkles', 'title' => 'Writing help in Chat', 'text' => 'Type a topic and get a clear, professional message ready to send, or let it polish a draft you wrote.'],
        ['icon' => 'bot', 'title' => 'AI Assistant', 'text' => 'Ask about your tasks, your team or how to do something in the app. It can look things up on the web, too.'],
        ['icon' => 'image', 'title' => 'Pictures on request', 'text' => 'Describe a picture and the assistant draws it for you.'],
    ];

    // Pricing: free during the soft launch, then a price per user a month, or a custom plan
    $pricePerUser = '$3';
    $salesEmail = config('mail.from.address'); // where "Contact us" on the custom plan writes to
    $plans = [
        [
            'name' => 'Soft launch', 'icon' => 'rocket', 'when' => 'Now, while we launch',
            'price' => 'Free', 'unit' => 'for your whole company',
            'text' => 'Every feature, for everyone in your company, free of charge during our soft launch.',
            'points' => ['Every feature included', 'Add your whole team', 'Built-in AI tools', 'Login details emailed to each person'],
            'badge' => 'Available now',
        ],
        [
            'name' => 'Standard', 'icon' => 'users', 'when' => 'After the soft launch',
            'price' => $pricePerUser, 'unit' => 'per user / month',
            'text' => 'Simple pricing that grows with your company: you pay for each person who uses it.',
            'points' => ['Everything in the soft launch', 'Every feature for every user', 'Pay only for the people you add'],
        ],
        [
            'name' => 'Custom', 'icon' => 'building-2', 'when' => 'For larger teams',
            'price' => 'Custom', 'unit' => "let's talk",
            'text' => 'For large teams or companies with special needs, we will put together a plan that fits.',
            'points' => ['A price for larger teams', 'A setup that fits your company', 'Help bringing your team on board'],
        ],
    ];

    $faqs = [
        ['q' => 'How much does it cost?', 'a' => "Nothing during our soft launch. After that, it's {$pricePerUser} a month for each user in your company. For large teams or special needs, contact us about a custom plan."],
        ['q' => 'Who can register a company?', 'a' => 'Anyone. Whoever registers a company becomes its admin. Each company can be registered once: if yours is already here, ask its admin to add you from My Team.'],
        ['q' => 'How do my colleagues get access?', 'a' => 'Their admin adds them on My Team, and they get their login details by email. They sign in with their email address and password.'],
        ['q' => 'Can I control what each person can do?', 'a' => 'Yes. Roles give access page by page, for example to view projects but not delete them. Each person can have one or more roles.'],
        ['q' => 'What are work updates?', 'a' => "Your company sets how often they are due on Update Timing. While someone is online, the app asks them at that interval what they've been working on, so progress is shared without extra meetings."],
        ['q' => "Is our company's information kept apart from other companies?", 'a' => "Yes. People only see their own company's colleagues, tasks, projects and chats."],
        ['q' => 'Does the AI send our information to another company?', 'a' => "No. The AI runs on the same server as {$appName}. Only when you ask the assistant to look something up on the web does your question go out to search the web."],
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="no-js">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>{{ $appName }} | Tasks, projects and team chat for your company</title>
    <meta name="description" content="{{ $appName }} brings your company's tasks, projects, calendar, team chat and work updates together, with roles that decide who sees and does what.">
    <meta name="theme-color" content="#6d28d9">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $appName }}">
    <meta property="og:description" content="Tasks, projects, team chat and work updates for your whole company, in one place.">
    <meta property="og:url" content="{{ url('/') }}">

    <meta property="og:image" content="{{ asset('images/brand/taxkflow-icon-512.png') }}">
    {{-- The TaxkFlow icons, made by tools/brand/build.mjs --}}
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="48x48">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700" rel="stylesheet" />

    {{-- landing.css: the website's own styles and motion, next to Tailwind's app.css --}}
    @vite(['resources/css/app.css', 'resources/css/landing.css', 'resources/js/landing.js'])
    <script>document.documentElement.classList.remove('no-js');</script>
</head>
<body class="bg-white font-sans text-slate-700 antialiased">
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[60] focus:rounded-full focus:bg-white focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-violet-700 focus:shadow-lg">
        Skip to content
    </a>

    {{-- Header --}}
    <header data-lp-header class="lp-header fixed inset-x-0 top-0 z-50">
        <div class="lp-header-bar">
            <div class="mx-auto flex h-18 max-w-7xl items-center justify-between gap-6 px-5 sm:px-8">
                <a href="{{ url('/') }}" class="group flex items-center rounded-2xl focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-violet-200">
                    <x-brand mark="size-10 transition duration-300 group-hover:-rotate-6 group-hover:scale-105" />
                </a>

                {{-- Seven links and the two buttons fit on one line from xl (1280px); below that, the menu button --}}
                <nav aria-label="Main" class="hidden items-center gap-1 xl:flex">
                    @foreach ($nav as $href => $label)
                        <a href="{{ $href }}" class="whitespace-nowrap rounded-full px-3 py-2 text-sm font-medium text-slate-600 2xl:px-4 transition hover:bg-violet-50 hover:text-violet-700 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-violet-200">{{ $label }}</a>
                    @endforeach
                </nav>

                <div class="hidden items-center gap-2 whitespace-nowrap xl:flex">
                    @auth
                        <a href="{{ url('/dashboard') }}" class="{{ $btnPrimary }} px-5 py-2.5">
                            Open dashboard <x-icon name="arrow-right" class="size-4" />
                        </a>
                    @else
                        <a href="{{ route('login') }}" class="rounded-full px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:text-violet-700 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-violet-200">Sign in</a>
                        <a href="{{ route('register') }}" class="{{ $btnPrimary }} px-5 py-2.5">
                            Get started <x-icon name="arrow-right" class="size-4" />
                        </a>
                    @endauth
                </div>

                <button type="button" data-lp-menu-button aria-controls="lp-menu" aria-expanded="false" aria-label="Open menu"
                    class="group flex size-11 items-center justify-center rounded-full text-[#0f0a2e] transition hover:bg-violet-50 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-violet-200 xl:hidden">
                    <x-icon name="menu" class="size-6 group-aria-expanded:hidden" />
                    <x-icon name="x" class="hidden size-6 group-aria-expanded:block" />
                </button>
            </div>

            <div id="lp-menu" data-lp-menu hidden class="border-t border-violet-100 px-5 pb-6 pt-3 sm:px-8 xl:hidden">
                <nav aria-label="Main" class="grid gap-1">
                    @foreach ($nav as $href => $label)
                        <a href="{{ $href }}" class="rounded-2xl px-4 py-3 text-base font-medium text-slate-700 transition hover:bg-violet-50 hover:text-violet-700">{{ $label }}</a>
                    @endforeach
                </nav>
                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                    @auth
                        <a href="{{ url('/dashboard') }}" class="{{ $btnPrimary }} sm:col-span-2">Open dashboard <x-icon name="arrow-right" class="size-4" /></a>
                    @else
                        <a href="{{ route('login') }}" class="{{ $btnSecondary }}">Sign in</a>
                        <a href="{{ route('register') }}" class="{{ $btnPrimary }}">Get started <x-icon name="arrow-right" class="size-4" /></a>
                    @endauth
                </div>
            </div>
        </div>
    </header>

    <main id="main">
        {{-- Hero: the headline comes in word by word; the app picture tilts towards the pointer and plays a little story
             (Arif finishes a task, a work update is typed and sent, a chat message arrives) while the team circles it;
             a band of features runs along the bottom. Motion in landing.css ("Hero"), pointer and play/pause in landing.js. --}}
        <section data-lp-hero class="lp-hero relative isolate overflow-hidden pb-14 pt-32 sm:pt-36 lg:pb-16 lg:pt-44">
            <div class="lp-grid absolute inset-0 -z-10" aria-hidden="true"></div>
            <div class="lp-hero-spot absolute inset-0 -z-10" aria-hidden="true"></div>
            <div class="lp-blob absolute -left-28 -top-28 -z-10 size-[30rem] rounded-full bg-violet-300/40 blur-3xl" aria-hidden="true"></div>
            <div class="lp-blob absolute -right-36 top-48 -z-10 size-[28rem] rounded-full bg-fuchsia-200/50 blur-3xl" style="animation-delay: -6s" aria-hidden="true"></div>
            <div class="lp-blob absolute -bottom-40 left-1/3 -z-10 size-[26rem] rounded-full bg-sky-200/40 blur-3xl" style="animation-delay: -11s" aria-hidden="true"></div>

            <div class="mx-auto grid max-w-7xl items-center gap-16 px-5 sm:px-8 lg:grid-cols-[1.05fr_1fr] lg:gap-12">
                <div class="max-w-2xl">
                    <a href="#ai" class="lp-in lp-hero-pill group relative inline-flex items-center gap-2.5 rounded-full bg-white/85 py-1 pl-1 pr-4 text-xs font-semibold text-violet-800 shadow-sm shadow-violet-900/5 backdrop-blur transition hover:bg-white focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-violet-200 sm:text-sm" style="--t: 0">
                        <span class="inline-flex items-center gap-1 rounded-full bg-gradient-to-r from-violet-600 to-fuchsia-500 px-2.5 py-1 text-[11px] font-bold uppercase tracking-wider text-white shadow-sm">
                            <x-icon name="sparkles" class="size-3.5" /> AI
                        </span>
                        Built-in AI, running on your own server
                        <x-icon name="arrow-right" class="size-3.5 transition duration-300 group-hover:translate-x-1" />
                    </a>
                    <h1 class="mt-7 text-4xl font-bold leading-[1.08] tracking-tight text-[#0f0a2e] sm:text-5xl lg:text-6xl">
                        @foreach (['Plan', 'the', 'work.', 'Track', 'the', 'day.'] as $w => $word)
                            <span class="lp-word" style="--t: {{ 150 + $w * 70 }}">{{ $word }}</span>
                        @endforeach
                        <span class="lp-hero-accent bg-gradient-to-r from-violet-600 via-fuchsia-500 to-indigo-600 bg-clip-text text-transparent">Keep everyone
                            <span class="relative inline-block whitespace-nowrap">in sync.<svg class="lp-squiggle pointer-events-none absolute -bottom-[0.12em] left-0 h-[0.22em] w-full overflow-visible" viewBox="0 0 200 12" preserveAspectRatio="none" aria-hidden="true">
                                <defs><linearGradient id="lp-squiggle-paint" x1="0" x2="1" y1="0" y2="0"><stop offset="0" stop-color="#8b5cf6" /><stop offset=".55" stop-color="#d946ef" /><stop offset="1" stop-color="#6366f1" /></linearGradient></defs>
                                <path d="M3 8 C 35 2, 65 11, 100 6 S 165 2, 197 7" pathLength="1" />
                            </svg></span></span>
                    </h1>
                    <p class="lp-in mt-7 max-w-xl text-lg leading-relaxed text-slate-600" style="--t: 750">
                        {{ $appName }} brings your company's tasks, projects, calendar, team chat and work updates together, with roles that decide exactly who sees and does what.
                    </p>
                    <div class="lp-in mt-9 flex flex-col gap-3 sm:flex-row sm:items-center" style="--t: 860">
                        @auth
                            <a href="{{ url('/dashboard') }}" class="lp-btn-shine group {{ $btnPrimary }} px-7 py-3.5 text-base">Open your dashboard <x-icon name="arrow-right" class="size-5 transition duration-300 group-hover:translate-x-1" /></a>
                        @else
                            <a href="{{ route('register') }}" class="lp-btn-shine group {{ $btnPrimary }} px-7 py-3.5 text-base">Register your company <x-icon name="arrow-right" class="size-5 transition duration-300 group-hover:translate-x-1" /></a>
                            <a href="{{ route('login') }}" class="{{ $btnSecondary }} px-7 py-3.5 text-base"><x-icon name="log-in" class="size-5" /> Sign in</a>
                        @endauth
                    </div>
                    <a href="#tour" class="lp-in group mt-6 inline-flex items-center gap-3 rounded-full pr-2 text-sm font-semibold text-violet-700 transition hover:text-violet-900 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-violet-200" style="--t: 960">
                        <span class="relative flex size-9 items-center justify-center rounded-full bg-white text-violet-700 shadow-md shadow-violet-900/10 ring-1 ring-violet-100 transition duration-300 group-hover:scale-110">
                            <span class="lp-ha lp-hero-ring absolute inset-0 rounded-full"></span>
                            <x-icon name="play" class="relative ml-0.5 size-3.5 fill-current" />
                        </span>
                        Watch the tour
                    </a>
                    <ul class="mt-8 flex flex-wrap gap-x-6 gap-y-3 text-sm text-slate-600">
                        @foreach (['Free during our soft launch', "You become your company's admin", 'Your team gets login details by email', 'AI that runs on your own server'] as $p => $point)
                            <li class="lp-in flex items-center gap-2" style="--t: {{ 1060 + $p * 70 }}">
                                <span class="flex size-5 items-center justify-center rounded-full bg-emerald-100 text-emerald-600"><x-icon name="check" class="size-3.5" /></span>
                                {{ $point }}
                            </li>
                        @endforeach
                    </ul>
                </div>

                {{-- Picture of the app: a task board, a work-update prompt and a chat message --}}
                <div class="lp-in relative isolate mx-auto w-full max-w-xl lg:max-w-none" style="--t: 300" aria-hidden="true">
                    {{-- A turning glow behind the picture, and the team on two rings around it (from xl: narrower, the
                         rings would run into the headline) --}}
                    <div class="lp-ha lp-hero-halo pointer-events-none absolute -inset-8 -z-10 rounded-[3rem] opacity-50 blur-3xl"></div>
                    <div class="pointer-events-none absolute left-1/2 top-1/2 -z-10 hidden size-[40rem] -translate-x-1/2 -translate-y-1/2 xl:block">
                        <div class="absolute inset-0 rounded-full border border-dashed border-violet-300/70"></div>
                        <div class="absolute inset-20 rounded-full border border-violet-200/70"></div>
                        <div class="lp-ha lp-orbit absolute inset-0">
                            @foreach ($heroOrbit as [$angle, $face, $gradient])
                                <span class="lp-orbit-item absolute left-1/2 top-1/2" style="--a: {{ $angle }}deg">
                                    <span class="lp-ha lp-orbit-face flex size-11 items-center justify-center rounded-full bg-gradient-to-br {{ $gradient }} text-xs font-bold text-white shadow-lg shadow-violet-900/25 ring-4 ring-white">
                                        @if (str_starts_with($face, 'icon:'))
                                            <x-icon :name="substr($face, 5)" class="size-5" />
                                        @else
                                            {{ $face }}
                                        @endif
                                    </span>
                                </span>
                            @endforeach
                        </div>
                    </div>

                    <div class="lp-hero-tilt">
                    <div class="rounded-[28px] border border-white bg-white/70 p-2 shadow-2xl shadow-violet-900/15 ring-1 ring-violet-100 backdrop-blur">
                        <div class="overflow-hidden rounded-[22px] bg-[#f4f3f8]">
                            <div class="flex items-center gap-2 border-b border-violet-100 bg-white px-4 py-3">
                                <span class="size-2.5 rounded-full bg-rose-300"></span>
                                <span class="size-2.5 rounded-full bg-amber-300"></span>
                                <span class="size-2.5 rounded-full bg-emerald-300"></span>
                                <span class="ml-3 rounded-full bg-[#f4f3f8] px-3 py-1 text-[11px] font-medium text-slate-500">{{ $appName }} · My Tasks</span>
                            </div>
                            <div class="grid grid-cols-[52px_1fr]">
                                <div class="flex flex-col items-center gap-3 bg-gradient-to-b from-[#3b1278] to-violet-700 py-4">
                                    <img src="{{ asset('images/brand/taxkflow-mark.svg') }}" alt="" width="32" height="32" class="size-8 rounded-xl ring-1 ring-white/25">
                                    @foreach (['list-checks', 'folder-kanban', 'calendar-days', 'messages-square', 'users'] as $i => $icon)
                                        <span class="flex size-8 items-center justify-center rounded-lg {{ $i === 0 ? 'bg-white text-violet-700 shadow' : 'text-white/70' }}">
                                            <x-icon :name="$icon" class="size-4" />
                                        </span>
                                    @endforeach
                                </div>
                                <div class="relative p-3 sm:p-4">
                                    <div class="flex items-center justify-between">
                                        <div>
                                            <p class="text-sm font-bold text-[#0f0a2e]">My Tasks</p>
                                            <p class="text-[11px] text-slate-500">This week</p>
                                        </div>
                                        <div class="flex -space-x-2">
                                            @foreach (['SR' => 'from-violet-500 to-indigo-700', 'NA' => 'from-fuchsia-500 to-violet-600', 'AK' => 'from-sky-500 to-violet-600'] as $initials => $gradient)
                                                <span class="flex size-7 items-center justify-center rounded-full bg-gradient-to-br {{ $gradient }} text-[10px] font-bold text-white ring-2 ring-[#f4f3f8]">{{ $initials }}</span>
                                            @endforeach
                                        </div>
                                    </div>
                                    <div class="mt-3 grid grid-cols-3 gap-2 sm:gap-3">
                                        @foreach ($board as $column)
                                            <div class="rounded-2xl bg-white/60 p-1.5 sm:p-2">
                                                <div class="flex items-center gap-1.5 px-1 pb-2 text-[10px] font-semibold uppercase tracking-wide text-slate-500">
                                                    <span class="size-2 rounded-full {{ $column['dot'] }}"></span>
                                                    <span class="truncate">{{ $column['title'] }}</span>
                                                    <span class="ml-auto hidden rounded-full bg-slate-100 px-1.5 sm:inline">{{ count($column['cards']) }}</span>
                                                </div>
                                                <div class="space-y-2">
                                                    @foreach ($column['cards'] as $card)
                                                        @php $live = $card['live'] ?? false; @endphp
                                                        <div @class(['relative rounded-xl bg-white p-2 shadow-sm ring-1 ring-slate-100 sm:p-2.5', 'lp-ha lp-hb-card z-10' => $live])>
                                                            <span class="inline-block rounded-full px-1.5 py-0.5 text-[9px] font-semibold {{ $card['tagClass'] }}">{{ $card['tag'] }}</span>
                                                            <p class="mt-1.5 text-[11px] font-semibold leading-snug sm:text-xs {{ ($card['done'] ?? false) ? 'text-slate-400 line-through' : 'text-[#0f0a2e]' }}">{{ $card['title'] }}</p>
                                                            @isset($card['progress'])
                                                                <div class="relative mt-2 h-1 overflow-hidden rounded-full bg-violet-100">
                                                                    @if ($live)
                                                                        {{-- Fills from 60% to done, and turns green --}}
                                                                        <div class="lp-ha lp-hb-fill h-full rounded-full bg-gradient-to-r from-violet-500 to-indigo-600"></div>
                                                                        <div class="lp-ha lp-hb-done absolute inset-0 rounded-full bg-gradient-to-r from-emerald-400 to-emerald-600"></div>
                                                                    @else
                                                                        <div class="lp-hb-bar h-full rounded-full bg-gradient-to-r from-violet-500 to-indigo-600" style="width: {{ $card['progress'] }}%"></div>
                                                                    @endif
                                                                </div>
                                                            @endisset
                                                            @if ($live)
                                                                <span class="lp-ha lp-hb-check absolute -right-1.5 -top-1.5 flex size-5 items-center justify-center rounded-full bg-emerald-500 text-white shadow ring-2 ring-white">
                                                                    <x-icon name="check" class="size-3" />
                                                                </span>
                                                                {{-- Arif's pointer: glides in, clicks the card, and moves on --}}
                                                                <span class="lp-ha lp-hc pointer-events-none absolute left-[58%] top-[48%] z-20">
                                                                    <span class="lp-ha lp-hc-ripple absolute -left-2 -top-2 size-5 rounded-full bg-sky-400/60"></span>
                                                                    <svg class="relative size-5 drop-shadow-md" viewBox="0 0 24 24" aria-hidden="true">
                                                                        <path d="M4.5 3.5 19 10.2l-6.4 1.9-2.3 6.3z" fill="#0ea5e9" stroke="#fff" stroke-width="1.6" stroke-linejoin="round" />
                                                                    </svg>
                                                                    <span class="absolute left-4 top-4 whitespace-nowrap rounded-full rounded-tl-sm bg-sky-500 px-2 py-0.5 text-[10px] font-semibold text-white shadow-md">Arif</span>
                                                                </span>
                                                            @endif
                                                            <div class="mt-2 flex items-center justify-between text-[10px] text-slate-400">
                                                                <span class="flex items-center gap-1">
                                                                    @if ($card['done'] ?? false)
                                                                        <x-icon name="circle-check" class="size-3 text-emerald-500" />
                                                                    @endif
                                                                    {{ $card['meta'] }}
                                                                </span>
                                                                <span class="hidden size-5 items-center justify-center rounded-full bg-violet-100 text-[8px] font-bold text-violet-700 sm:flex">{{ $card['who'] }}</span>
                                                            </div>
                                                        </div>
                                                    @endforeach
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>

                                    {{-- The note that comes up once Arif's task is done --}}
                                    <div class="lp-ha lp-hb-toast absolute bottom-3 right-3 flex items-center gap-2.5 rounded-xl bg-[#0f0a2e] py-2 pl-2 pr-3.5 text-[11px] leading-tight text-violet-200 shadow-xl shadow-violet-900/30">
                                        <span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-emerald-500 text-white"><x-icon name="check" class="size-3.5" /></span>
                                        <span class="whitespace-nowrap"><span class="block font-semibold text-white">Arif completed a task</span>Plan the product launch</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    </div>

                    {{-- Who is online now (large screens) --}}
                    <div class="lp-depth absolute -top-6 left-8 hidden items-center gap-2.5 rounded-full bg-white/90 py-1.5 pl-1.5 pr-3.5 shadow-xl shadow-violet-900/15 ring-1 ring-violet-100 backdrop-blur lg:flex" style="--z: 34">
                        <span class="flex -space-x-2">
                            @foreach (['SR' => 'from-violet-500 to-indigo-700', 'NA' => 'from-fuchsia-500 to-violet-600', 'AK' => 'from-sky-500 to-violet-600'] as $initials => $gradient)
                                <span class="flex size-7 items-center justify-center rounded-full bg-gradient-to-br {{ $gradient }} text-[10px] font-bold text-white ring-2 ring-white">{{ $initials }}</span>
                            @endforeach
                        </span>
                        <span class="text-xs font-semibold text-[#0f0a2e]">6 online now</span>
                        <span class="relative flex size-2">
                            <span class="lp-ha lp-hero-ping absolute inset-0 rounded-full bg-emerald-400"></span>
                            <span class="relative size-2 rounded-full bg-emerald-500"></span>
                        </span>
                    </div>

                    {{-- A work update is typed and sent --}}
                    <div class="lp-depth absolute -right-3 -top-8 hidden w-64 sm:block lg:-right-6" style="--z: 26">
                        <div class="lp-float rounded-2xl bg-white p-4 shadow-xl shadow-violet-900/15 ring-1 ring-violet-100">
                            <p class="flex items-center gap-2 text-xs font-semibold text-violet-700"><x-icon name="timer" class="size-4" /> Work update due</p>
                            <p class="mt-1.5 text-sm font-medium leading-snug text-[#0f0a2e]">What have you been working on this past hour?</p>
                            <div class="relative mt-3 flex items-center justify-between gap-2 overflow-hidden rounded-lg bg-[#f4f3f8] px-3 py-2 text-[11px] text-slate-600">
                                <span class="relative whitespace-nowrap">
                                    <span class="lp-ha lp-wu-type inline-block">Finished the launch checklist</span>
                                    <span class="lp-ha lp-wu-caret absolute inset-y-0 w-px bg-violet-500"></span>
                                </span>
                                <span class="lp-ha lp-wu-send shrink-0 rounded-full bg-violet-600 px-2 py-0.5 font-semibold text-white">Send</span>
                                <span class="lp-ha lp-wu-sent absolute inset-0 flex items-center gap-1.5 bg-emerald-50 px-3 font-semibold text-emerald-700">
                                    <x-icon name="circle-check" class="size-3.5" /> Update sent
                                </span>
                            </div>
                        </div>
                    </div>

                    {{-- A chat message arrives, written with Intelligence --}}
                    <div class="lp-depth absolute -bottom-24 -left-3 hidden w-64 sm:block lg:-left-10" style="--z: 20">
                        <div class="lp-float-late rounded-2xl bg-white p-4 shadow-xl shadow-violet-900/15 ring-1 ring-violet-100">
                            <div class="flex items-center gap-2.5">
                                <span class="flex size-8 items-center justify-center rounded-full bg-gradient-to-br from-violet-500 to-indigo-700 text-violet-50"><x-icon name="users" class="size-4" /></span>
                                <div>
                                    <p class="text-xs font-semibold text-[#0f0a2e]">Sales team</p>
                                    <p class="text-[11px] text-slate-500">Group chat · 4 people</p>
                                </div>
                            </div>
                            <div class="relative mt-3">
                                <span class="lp-ha lp-ch-dots absolute left-0 top-0 inline-flex items-center gap-1 rounded-2xl rounded-tl-sm bg-violet-50 px-3 py-3">
                                    @foreach ([0, 150, 300] as $delay)
                                        <span class="lp-ha lp-ch-dot size-1.5 rounded-full bg-violet-400" style="animation-delay: {{ $delay }}ms"></span>
                                    @endforeach
                                </span>
                                <p class="lp-ha lp-ch-msg rounded-2xl rounded-tl-sm bg-violet-50 px-3 py-2 text-[13px] leading-snug text-slate-700">Could you review the launch plan before Friday? Thank you!</p>
                            </div>
                            <p class="lp-ha lp-ch-ai mt-2 flex items-center gap-1 text-[11px] font-medium text-violet-600"><x-icon name="wand-sparkles" class="size-3.5" /> Written with Intelligence</p>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Everything in the app, running past (pauses under the pointer) --}}
            <div class="lp-in lp-marquee relative mt-20 sm:mt-32 lg:mt-28" style="--t: 1250" aria-hidden="true">
                <div class="lp-marquee-track flex w-max">
                    @foreach ([1, 2] as $copy)
                        <div class="flex shrink-0 gap-3 pr-3">
                            @foreach ($heroMarquee as [$icon, $label])
                                <span class="inline-flex items-center gap-2 whitespace-nowrap rounded-full border border-violet-100 bg-white/80 px-4 py-2 text-sm font-medium text-slate-600 shadow-sm backdrop-blur">
                                    <x-icon :name="$icon" class="size-4 text-violet-600" /> {{ $label }}
                                </span>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- Tour video, full width on a dark band: public/videos/task-manager-tour.mp4 (with a voice-over), made by
             tools/marketing-video (see its README). Its dark background is the band's colour, so the two run together. --}}
        <section id="tour" class="scroll-mt-18 bg-[#0a0618]">
            <h2 class="sr-only">A tour of {{ $appName }}</h2>
            <figure class="relative">
                {{-- Shown by landing.js in place of the video's own controls until it first plays --}}
                <button type="button" data-lp-tour-play hidden
                    class="absolute inset-0 z-10 m-auto flex h-fit w-fit items-center gap-3 rounded-full bg-white/95 py-3 pl-3 pr-6 text-base font-semibold text-violet-700 shadow-2xl shadow-black/40 ring-1 ring-white/40 transition duration-300 hover:scale-105 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-violet-400 sm:text-lg">
                    <span class="flex size-11 items-center justify-center rounded-full bg-gradient-to-br from-violet-600 to-indigo-700 text-white shadow-lg shadow-violet-600/30 sm:size-14">
                        <x-icon name="play" class="size-5 fill-current sm:size-6" />
                    </span>
                    Play with sound
                </button>
                {{-- Shown by landing.js while the video plays without sound (it starts muted: browsers only autoplay that way) --}}
                <button type="button" data-lp-tour-sound hidden
                    class="absolute right-3 top-3 z-10 inline-flex items-center gap-2 rounded-full bg-black/60 px-4 py-2 text-sm font-semibold text-white ring-1 ring-white/25 backdrop-blur transition hover:bg-black/80 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-violet-400 sm:right-6 sm:top-6 sm:px-5 sm:py-2.5 sm:text-base">
                    <x-icon name="volume-x" class="size-4 sm:size-5" /> Turn on sound
                </button>
                <video data-lp-tour class="block aspect-video w-full bg-[#0a0618]"
                    poster="{{ $tourFile('task-manager-tour-poster.jpg') }}" width="1920" height="1080"
                    muted loop playsinline controls preload="none" aria-describedby="tour-summary">
                    <source src="{{ $tourFile('task-manager-tour.mp4') }}" type="video/mp4">
                    @if (file_exists(public_path('videos/task-manager-tour.en.vtt')))
                        <track kind="captions" srclang="en" label="English" src="{{ $tourFile('task-manager-tour.en.vtt') }}">
                    @endif
                    <a href="{{ $tourFile('task-manager-tour.mp4') }}">Download the tour video (MP4)</a>
                </video>
                <figcaption id="tour-summary" class="sr-only">
                    A short tour with a voice-over; captions are available. Sara registers her company, Oakridge Studio, and
                    becomes its admin. She adds three people on My Team, who get their login details by email. A task moves
                    from Pending to In progress to Completed. Sara answers a work-update prompt and sees her online time. In
                    Team chat, Intelligence writes a reply from a few words. Last, a Team Lead role gets its access, page by page.
                </figcaption>
            </figure>

            <ol data-lp-chapters class="flex flex-wrap justify-center gap-2 border-t border-white/10 px-5 py-6 sm:px-8" aria-label="Jump to a part of the tour">
                @foreach ($tourChapters as $chapter)
                    <li>
                        <button type="button" data-from="{{ $chapter['from'] }}" data-to="{{ $chapter['to'] }}" aria-current="false"
                            class="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/5 px-4 py-2 text-sm font-medium text-violet-100 transition hover:border-violet-400 hover:bg-white/10 hover:text-white focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-violet-400/50 aria-[current=true]:border-violet-500 aria-[current=true]:bg-violet-600 aria-[current=true]:text-white">
                            <x-icon :name="$chapter['icon']" class="size-4" />
                            {{ $chapter['label'] }}
                        </button>
                    </li>
                @endforeach
            </ol>
        </section>

        {{-- Features: a grid of cards, each with a small moving picture of the feature (landing.css, landing.js) --}}
        <section id="features" data-lp-features class="lp-features relative isolate scroll-mt-20 overflow-hidden py-20 lg:py-28">
            <div class="lp-grid absolute inset-0 -z-10 opacity-70" aria-hidden="true"></div>
            <div class="lp-blob absolute left-1/2 top-40 -z-10 h-[34rem] w-[54rem] -translate-x-1/2 rounded-full bg-violet-200/45 blur-3xl" aria-hidden="true"></div>
            <div class="lp-blob absolute -right-40 bottom-0 -z-10 size-[26rem] rounded-full bg-fuchsia-200/40 blur-3xl" style="animation-delay: -7s" aria-hidden="true"></div>

            <div class="mx-auto max-w-7xl px-5 sm:px-8">
                <div class="lp-reveal mx-auto max-w-2xl text-center">
                    <p class="inline-flex items-center gap-2 rounded-full border border-violet-200 bg-white/80 px-4 py-1.5 text-xs font-semibold uppercase tracking-[0.18em] text-violet-700 shadow-sm backdrop-blur">
                        <x-icon name="sparkles" class="size-3.5" /> Features
                    </p>
                    <h2 class="mt-5 text-3xl font-bold tracking-tight text-[#0f0a2e] sm:text-5xl sm:leading-[1.1]">
                        Everything your team works on,
                        <span class="lp-shine bg-gradient-to-r from-violet-600 via-fuchsia-500 to-indigo-600 bg-clip-text text-transparent">in one place</span>
                    </h2>
                    <p class="mt-5 text-lg leading-relaxed text-slate-600">From a single task to a whole project, and the conversations around it.</p>
                </div>

                <div class="lp-features-grid mt-14 grid gap-5 md:grid-cols-2 lg:mt-16 lg:grid-cols-4">
                    @foreach ($features as $i => $feature)
                        <article class="lp-feature lp-reveal group relative flex flex-col rounded-3xl border border-violet-100 bg-white/90 p-4 shadow-sm backdrop-blur hover:-translate-y-1 hover:shadow-2xl hover:shadow-violet-900/10 {{ $feature['card'] ?? '' }}" style="--lp-delay: {{ ($i % 4) * 80 }}ms">
                            <x-landing.feature-visual :name="$feature['visual']" class="{{ $feature['picture'] ?? 'h-40' }}" />
                            <div class="px-2 pb-2 pt-5">
                                <div class="flex items-center gap-3">
                                    <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-violet-50 text-violet-700 ring-1 ring-violet-100 transition duration-300 group-hover:rotate-[-6deg] group-hover:scale-110 group-hover:bg-gradient-to-br group-hover:from-violet-600 group-hover:to-indigo-700 group-hover:text-white group-hover:ring-transparent">
                                        <x-icon :name="$feature['icon']" class="size-4" />
                                    </span>
                                    <h3 class="text-base font-semibold text-[#0f0a2e]">{{ $feature['title'] }}</h3>
                                </div>
                                <p class="mt-3 text-sm leading-relaxed text-slate-600">{{ $feature['text'] }}</p>
                            </div>
                        </article>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- How it works: three steps on a dark band. While it is on screen, landing.js lights one step after another:
             the line runs on to the next step, the lit card glows and its small picture plays (landing.css). --}}
        <section id="how-it-works" data-lp-steps class="lp-steps relative isolate scroll-mt-20 overflow-hidden bg-[#0a0618] py-20 text-white lg:py-28">
            <div class="lp-steps-grid absolute inset-0 -z-10" aria-hidden="true"></div>
            <div class="absolute inset-x-0 top-0 -z-10 h-px bg-gradient-to-r from-transparent via-violet-400/50 to-transparent" aria-hidden="true"></div>
            <div class="lp-blob absolute -left-40 top-16 -z-10 size-[30rem] rounded-full bg-violet-600/25 blur-3xl" aria-hidden="true"></div>
            <div class="lp-blob absolute -bottom-32 -right-40 -z-10 size-[32rem] rounded-full bg-fuchsia-600/20 blur-3xl" style="animation-delay: -8s" aria-hidden="true"></div>
            <div class="absolute left-1/2 top-1/2 -z-10 h-72 w-[64rem] max-w-full -translate-x-1/2 rounded-full bg-indigo-600/15 blur-3xl" aria-hidden="true"></div>

            <div class="mx-auto max-w-7xl px-5 sm:px-8">
                <div class="lp-reveal mx-auto max-w-2xl text-center">
                    <p class="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/5 px-4 py-1.5 text-xs font-semibold uppercase tracking-[0.18em] text-violet-200 backdrop-blur">
                        <x-icon name="rocket" class="size-3.5" /> How it works
                    </p>
                    <h2 class="mt-5 text-3xl font-bold tracking-tight sm:text-5xl sm:leading-[1.1]">
                        Up and running in
                        <span class="lp-shine bg-gradient-to-r from-violet-300 via-fuchsia-300 to-indigo-300 bg-clip-text text-transparent">three steps</span>
                    </h2>
                    <p class="mt-5 text-lg leading-relaxed text-violet-100/75">No setup project, no training day. Register, add your people, and get to work.</p>
                </div>

                <ol class="mt-14 grid gap-6 lg:mt-20 lg:grid-cols-3 lg:gap-8">
                    @foreach ($steps as $i => $step)
                        <li data-lp-step class="lp-step lp-reveal relative grid grid-cols-[2.75rem_minmax(0,1fr)] items-start gap-x-3 sm:gap-x-4 lg:flex lg:flex-col lg:items-stretch" style="--lp-delay: {{ $i * 120 }}ms">
                            {{-- The step's place on the line: its icon, with its number (a tick once it is done) --}}
                            <span class="lp-step-node relative isolate flex size-11 items-center justify-center rounded-2xl bg-[#150d30] text-white ring-1 ring-inset ring-white/15 lg:mx-auto lg:size-16" aria-hidden="true">
                                <span class="lp-step-halo absolute -inset-1.5 rounded-[1.25rem] lg:rounded-[1.5rem]"></span>
                                <span class="lp-step-node-bg absolute inset-0 rounded-[inherit] bg-gradient-to-br from-violet-500 via-violet-600 to-fuchsia-600 shadow-lg shadow-violet-950/60"></span>
                                <x-icon :name="$step['icon']" class="relative size-5 lg:size-7" />
                                <span class="lp-step-badge absolute -right-1.5 -top-1.5 flex size-5 items-center justify-center rounded-full bg-white text-[10px] font-bold text-violet-700 shadow ring-2 ring-[#0a0618] lg:-right-2 lg:-top-2 lg:size-6 lg:text-xs">
                                    <span class="lp-step-badge-num">{{ $i + 1 }}</span>
                                    <x-icon name="check" class="lp-step-badge-check absolute size-3 lg:size-3.5" />
                                </span>
                            </span>
                            @unless ($loop->last)
                                <span class="lp-step-link" aria-hidden="true"><span class="lp-step-link-fill"></span><span class="lp-step-spark"></span></span>
                            @endunless

                            <div class="lp-step-card relative flex flex-col overflow-hidden rounded-3xl bg-white/[0.04] p-5 backdrop-blur-sm sm:p-7 lg:mt-8 lg:flex-1">
                                <div class="relative flex items-start justify-between gap-4">
                                    <h3 class="text-lg font-semibold sm:text-xl"><span class="sr-only">Step {{ $i + 1 }}: </span>{{ $step['title'] }}</h3>
                                    <span class="lp-step-numeral -my-1.5 shrink-0 select-none text-5xl font-black leading-none tracking-tight" aria-hidden="true">0{{ $i + 1 }}</span>
                                </div>
                                <p class="relative mt-2 text-sm leading-relaxed text-violet-100/75">{{ $step['text'] }}</p>
                                <div class="mt-auto pt-6">
                                    <x-landing.step-visual :name="$step['visual']" />
                                </div>
                                <span class="lp-step-timer absolute inset-x-0 bottom-0 h-0.5 bg-gradient-to-r from-violet-400 via-fuchsia-400 to-indigo-400" aria-hidden="true"></span>
                            </div>
                        </li>
                    @endforeach
                </ol>

                <div class="lp-reveal mt-14 flex flex-col items-center justify-center gap-4 sm:flex-row lg:mt-16">
                    @auth
                        <a href="{{ url('/dashboard') }}" class="lp-steps-cta {{ $btnPrimary }} px-7 py-3.5 text-base">Open your dashboard <x-icon name="arrow-right" class="size-5" /></a>
                    @else
                        <a href="{{ route('register') }}" class="lp-steps-cta {{ $btnPrimary }} px-7 py-3.5 text-base">Start with step one <x-icon name="arrow-right" class="size-5" /></a>
                        <p class="flex items-center gap-2 text-sm text-violet-100/70">
                            <span class="flex size-5 items-center justify-center rounded-full bg-emerald-400/15 text-emerald-300"><x-icon name="check" class="size-3.5" /></span>
                            Free during our soft launch
                        </p>
                    @endauth
                </div>
            </div>
        </section>

        {{-- Roles & access --}}
        <section id="control" class="scroll-mt-20 py-20 lg:py-28">
            <div class="mx-auto grid max-w-7xl items-center gap-14 px-5 sm:px-8 lg:grid-cols-2 lg:gap-20">
                <div>
                    <div class="lp-reveal">
                        <p class="text-sm font-semibold uppercase tracking-[0.18em] text-violet-600">Roles &amp; access</p>
                        <h2 class="mt-3 text-3xl font-bold tracking-tight text-[#0f0a2e] sm:text-4xl">Everyone sees exactly what they should</h2>
                        <p class="mt-4 text-lg leading-relaxed text-slate-600">You decide who can open each page and what they can do there, from a new starter to a department head.</p>
                    </div>
                    <ul class="mt-10 grid gap-6 sm:grid-cols-2">
                        @foreach ($controls as $i => $control)
                            <li class="lp-reveal" style="transition-delay: {{ $i * 70 }}ms">
                                <span class="flex size-10 items-center justify-center rounded-xl bg-violet-50 text-violet-700 ring-1 ring-violet-100">
                                    <x-icon :name="$control['icon']" class="size-5" />
                                </span>
                                <h3 class="mt-4 font-semibold text-[#0f0a2e]">{{ $control['title'] }}</h3>
                                <p class="mt-1.5 text-sm leading-relaxed text-slate-600">{{ $control['text'] }}</p>
                            </li>
                        @endforeach
                    </ul>
                </div>

                {{-- Picture of the role editor --}}
                <div class="lp-reveal relative" style="transition-delay: 150ms" aria-hidden="true">
                    <div class="absolute -inset-6 -z-10 rounded-[40px] bg-gradient-to-br from-violet-100 via-fuchsia-50 to-white"></div>
                    <div class="rounded-3xl bg-white p-6 shadow-2xl shadow-violet-900/10 ring-1 ring-violet-100 sm:p-8">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">Role</p>
                                <p class="mt-1 text-xl font-bold text-[#0f0a2e]">Team Lead</p>
                            </div>
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-violet-50 px-3 py-1 text-xs font-semibold text-violet-700 ring-1 ring-violet-100">
                                <x-icon name="layers" class="size-3.5" /> Sales department
                            </span>
                        </div>
                        <div class="mt-6 divide-y divide-slate-100 rounded-2xl ring-1 ring-slate-100">
                            @foreach ($rolePreview as $page => $actions)
                                <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                                    <p class="text-sm font-semibold text-[#0f0a2e]">{{ $page }}</p>
                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach ($actions as $action => $allowed)
                                            <span class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-medium {{ $allowed ? 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-100' : 'bg-slate-50 text-slate-400 ring-1 ring-slate-100' }}">
                                                <x-icon :name="$allowed ? 'check' : 'minus'" class="size-3" />
                                                {{ $action }}
                                            </span>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        <div class="mt-6 flex items-center justify-between">
                            <div class="flex -space-x-2">
                                @foreach (['SR' => 'from-violet-500 to-indigo-700', 'MR' => 'from-emerald-500 to-teal-600', 'AK' => 'from-sky-500 to-violet-600'] as $initials => $gradient)
                                    <span class="flex size-8 items-center justify-center rounded-full bg-gradient-to-br {{ $gradient }} text-[11px] font-bold text-white ring-2 ring-white">{{ $initials }}</span>
                                @endforeach
                            </div>
                            <p class="text-sm text-slate-500">3 people have this role</p>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- AI tools --}}
        <section id="ai" class="relative isolate scroll-mt-20 overflow-hidden bg-[#140b2e] py-20 text-white lg:py-28">
            <div class="absolute left-1/2 top-0 -z-10 h-[32rem] w-[60rem] -translate-x-1/2 rounded-full bg-violet-600/30 blur-3xl" aria-hidden="true"></div>
            <div class="mx-auto max-w-7xl px-5 sm:px-8">
                <div class="lp-reveal mx-auto max-w-2xl text-center">
                    <p class="text-sm font-semibold uppercase tracking-[0.18em] text-violet-300">AI tools</p>
                    <h2 class="mt-3 text-3xl font-bold tracking-tight sm:text-4xl">Built-in AI that runs on your own server</h2>
                    <p class="mt-4 text-lg leading-relaxed text-violet-100/80">Help with writing, answers and pictures, without sending your tasks and messages to an outside AI company.</p>
                </div>

                <div class="mt-14 grid gap-5 md:grid-cols-3">
                    @foreach ($aiTools as $i => $tool)
                        <article class="lp-reveal rounded-3xl border border-white/10 bg-white/[0.04] p-7 backdrop-blur transition duration-300 hover:-translate-y-1 hover:border-violet-400/40 hover:bg-white/[0.07]" style="transition-delay: {{ $i * 90 }}ms">
                            <span class="flex size-12 items-center justify-center rounded-2xl bg-gradient-to-br from-violet-500 to-fuchsia-500 text-white shadow-lg shadow-violet-900/40">
                                <x-icon :name="$tool['icon']" class="size-6" />
                            </span>
                            <h3 class="mt-6 text-lg font-semibold">{{ $tool['title'] }}</h3>
                            <p class="mt-2 text-sm leading-relaxed text-violet-100/75">{{ $tool['text'] }}</p>
                        </article>
                    @endforeach
                </div>

                <p class="lp-reveal mx-auto mt-12 flex max-w-2xl items-start justify-center gap-3 text-center text-sm text-violet-100/70 sm:items-center">
                    <x-icon name="server" class="mt-0.5 size-5 text-violet-300 sm:mt-0" />
                    The models run on the same server as {{ $appName }}. Only web look-ups you ask for go out to the internet.
                </p>
            </div>
        </section>

        {{-- Pricing: hidden for now ($showPricing at the top) --}}
        @if ($showPricing)
        <section id="pricing" class="scroll-mt-20 bg-[#f7f5fd] py-20 lg:py-28">
            <div class="mx-auto max-w-6xl px-5 sm:px-8">
                <div class="lp-reveal mx-auto max-w-2xl text-center">
                    <p class="text-sm font-semibold uppercase tracking-[0.18em] text-violet-600">Pricing</p>
                    <h2 class="mt-3 text-3xl font-bold tracking-tight text-[#0f0a2e] sm:text-4xl">Free while we launch. Simple after that.</h2>
                    <p class="mt-4 text-lg leading-relaxed text-slate-600">
                        Use every feature free during our soft launch. After that, it's {{ $pricePerUser }} a month for each user in your company, or talk to us about a custom plan.
                    </p>
                </div>

                <div class="mt-14 grid items-stretch gap-6 lg:mt-16 lg:grid-cols-3">
                    @foreach ($plans as $i => $plan)
                        @php $featured = isset($plan['badge']); @endphp
                        <article @class([
                            'lp-reveal relative flex flex-col rounded-3xl bg-white p-8 transition duration-300',
                            'shadow-2xl shadow-violet-900/15 ring-2 ring-violet-500 lg:-my-4 lg:py-12' => $featured,
                            'shadow-sm ring-1 ring-violet-100 hover:-translate-y-1 hover:shadow-xl hover:shadow-violet-900/5' => ! $featured,
                        ]) style="transition-delay: {{ $i * 90 }}ms">
                            @if ($featured)
                                <span class="absolute -top-3.5 left-8 inline-flex items-center gap-1.5 rounded-full bg-gradient-to-r from-violet-600 to-indigo-700 px-3.5 py-1 text-xs font-semibold text-white shadow-lg shadow-violet-600/30">
                                    <x-icon name="sparkles" class="size-3.5" /> {{ $plan['badge'] }}
                                </span>
                            @endif

                            <div class="flex items-center gap-3">
                                <span @class([
                                    'flex size-11 items-center justify-center rounded-2xl',
                                    'bg-gradient-to-br from-violet-600 to-indigo-700 text-white shadow-lg shadow-violet-600/30' => $featured,
                                    'bg-violet-50 text-violet-700 ring-1 ring-violet-100' => ! $featured,
                                ])>
                                    <x-icon :name="$plan['icon']" class="size-5" />
                                </span>
                                <div>
                                    <h3 class="text-lg font-semibold text-[#0f0a2e]">{{ $plan['name'] }}</h3>
                                    <p class="text-sm text-slate-500">{{ $plan['when'] }}</p>
                                </div>
                            </div>

                            <p class="mt-7 flex flex-wrap items-baseline gap-x-2">
                                <span class="text-5xl font-bold tracking-tight text-[#0f0a2e]">{{ $plan['price'] }}</span>
                                <span class="text-sm font-medium text-slate-500">{{ $plan['unit'] }}</span>
                            </p>
                            <p class="mt-4 text-sm leading-relaxed text-slate-600">{{ $plan['text'] }}</p>

                            <ul class="mt-7 space-y-3 border-t border-violet-100 pt-7 text-sm text-slate-700">
                                @foreach ($plan['points'] as $point)
                                    <li class="flex items-start gap-3">
                                        <span class="mt-px flex size-5 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-emerald-600"><x-icon name="check" class="size-3.5" /></span>
                                        {{ $point }}
                                    </li>
                                @endforeach
                            </ul>

                            <div class="mt-auto pt-9">
                                @if ($plan['name'] === 'Custom')
                                    @if ($salesEmail)
                                        <a href="mailto:{{ $salesEmail }}?subject={{ rawurlencode("Custom plan for {$appName}") }}" class="{{ $btnSecondary }} w-full">
                                            <x-icon name="mail" class="size-4" /> Contact us
                                        </a>
                                        <p class="mt-3 text-center text-xs text-slate-500">{{ $salesEmail }}</p>
                                    @endif
                                @else
                                    @auth
                                        <a href="{{ url('/dashboard') }}" class="{{ $featured ? $btnPrimary : $btnSecondary }} w-full">Open your dashboard <x-icon name="arrow-right" class="size-4" /></a>
                                    @else
                                        <a href="{{ route('register') }}" class="{{ $featured ? $btnPrimary : $btnSecondary }} w-full">
                                            {{ $featured ? 'Register your company' : 'Start free now' }} <x-icon name="arrow-right" class="size-4" />
                                        </a>
                                        @unless ($featured)
                                            <p class="mt-3 text-center text-xs text-slate-500">Companies that join now start free.</p>
                                        @endunless
                                    @endauth
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>

                <p class="lp-reveal mt-12 text-center text-sm text-slate-500">
                    Prices are in US dollars. Everyone with an account in your company counts as one user, admins included.
                </p>
            </div>
        </section>
        @endif

        {{-- FAQ --}}
        <section id="faq" class="scroll-mt-20 py-20 lg:py-28">
            <div class="mx-auto max-w-3xl px-5 sm:px-8">
                <div class="lp-reveal text-center">
                    <p class="text-sm font-semibold uppercase tracking-[0.18em] text-violet-600">FAQ</p>
                    <h2 class="mt-3 text-3xl font-bold tracking-tight text-[#0f0a2e] sm:text-4xl">Questions, answered</h2>
                </div>

                <div class="mt-12 space-y-3">
                    @foreach ($faqs as $faq)
                        <details class="lp-faq lp-reveal group rounded-2xl border border-violet-100 bg-white px-6 shadow-sm transition open:border-violet-200 open:shadow-md">
                            <summary class="flex cursor-pointer items-center justify-between gap-4 py-5 text-left font-semibold text-[#0f0a2e] focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-violet-200 rounded-xl">
                                {{ $faq['q'] }}
                                <span class="lp-chevron flex size-8 shrink-0 items-center justify-center rounded-full bg-violet-50 text-violet-700 transition-transform duration-300">
                                    <x-icon name="chevron-down" class="size-4" />
                                </span>
                            </summary>
                            <p class="pb-5 pr-12 text-sm leading-relaxed text-slate-600">{{ $faq['a'] }}</p>
                        </details>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- Call to action --}}
        <section class="px-5 pb-20 sm:px-8 lg:pb-28">
            <div class="lp-reveal relative isolate mx-auto max-w-6xl overflow-hidden rounded-[32px] bg-gradient-to-br from-violet-600 via-violet-700 to-indigo-900 px-6 py-16 text-center shadow-2xl shadow-violet-900/30 sm:px-12 lg:py-20">
                <div class="lp-blob absolute -left-20 -top-20 -z-10 size-72 rounded-full bg-fuchsia-400/30 blur-3xl" aria-hidden="true"></div>
                <div class="lp-blob absolute -bottom-24 -right-16 -z-10 size-80 rounded-full bg-sky-400/20 blur-3xl" style="animation-delay: -8s" aria-hidden="true"></div>
                <h2 class="mx-auto max-w-2xl text-3xl font-bold tracking-tight text-white sm:text-4xl">Bring your team's work together today</h2>
                <p class="mx-auto mt-4 max-w-xl text-lg leading-relaxed text-violet-100">Register your company, add your people, and see everything that's happening in one place. It's free during our soft launch.</p>
                <div class="mt-9 flex flex-col justify-center gap-3 sm:flex-row">
                    @auth
                        <a href="{{ url('/dashboard') }}" class="inline-flex items-center justify-center gap-2 rounded-full bg-white px-7 py-3.5 text-base font-semibold text-violet-700 shadow-lg transition duration-300 hover:-translate-y-0.5 hover:shadow-xl focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-white/50">
                            Open your dashboard <x-icon name="arrow-right" class="size-5" />
                        </a>
                    @else
                        <a href="{{ route('register') }}" class="inline-flex items-center justify-center gap-2 rounded-full bg-white px-7 py-3.5 text-base font-semibold text-violet-700 shadow-lg transition duration-300 hover:-translate-y-0.5 hover:shadow-xl focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-white/50">
                            Register your company <x-icon name="arrow-right" class="size-5" />
                        </a>
                        <a href="{{ route('login') }}" class="inline-flex items-center justify-center gap-2 rounded-full border border-white/40 px-7 py-3.5 text-base font-semibold text-white transition duration-300 hover:-translate-y-0.5 hover:bg-white/10 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-white/40">
                            Sign in
                        </a>
                    @endauth
                </div>
            </div>
        </section>
    </main>

    {{-- Footer --}}
    <footer class="border-t border-violet-100 bg-[#f7f5fd]">
        <div class="mx-auto flex max-w-7xl flex-col gap-8 px-5 py-12 sm:px-8 md:flex-row md:items-center md:justify-between">
            <div class="max-w-sm">
                <a href="{{ url('/') }}" class="inline-flex items-center rounded-2xl focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-violet-200">
                    <x-brand mark="size-9" name="text-base" />
                </a>
                <p class="mt-3 text-sm leading-relaxed text-slate-500">Tasks, projects, team chat and work updates for your whole company, in one place.</p>
            </div>
            <nav aria-label="Footer" class="flex flex-wrap gap-x-6 gap-y-3 text-sm font-medium text-slate-600">
                @foreach ($nav as $href => $label)
                    <a href="{{ $href }}" class="transition hover:text-violet-700">{{ $label }}</a>
                @endforeach
                @guest
                    <a href="{{ route('login') }}" class="transition hover:text-violet-700">Sign in</a>
                    <a href="{{ route('register') }}" class="transition hover:text-violet-700">Register</a>
                @endguest
            </nav>
        </div>
        <div class="border-t border-violet-100">
            <p class="mx-auto max-w-7xl px-5 py-6 text-sm text-slate-500 sm:px-8">© {{ now()->year }} {{ $appName }}. All rights reserved.</p>
        </div>
    </footer>
</body>
</html>
