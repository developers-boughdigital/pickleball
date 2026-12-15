@php
    use App\Support\Articles\Studio;

    // 'short' and 'rail' are the tablet rail's label and icon; 'role' / 'can' limit who sees an item.
    // Videos are articles too: their list, editor and history count as "Videos", not "All articles".
    $onArticle = request()->route('article');
    $videosHere = request()->routeIs('admin.articles.*') && (request()->query('type') === 'video' || ($onArticle instanceof \App\Models\Article && $onArticle->isVideo()));
    $articleScreens = $videosHere ? [] : ['admin.articles.index', 'admin.articles.edit', 'admin.articles.revisions'];
    $newScreens = $videosHere ? [] : ['admin.articles.create', 'admin.articles.claude'];
    $videoScreens = $videosHere ? ['admin.articles.*'] : [];
    $articles = Studio::separate()
        // Separate studio: just one link across to it.
        ? ['label' => 'Article studio', 'short' => 'Studio', 'icon' => 'align-left', 'rail' => 'align-left', 'route' => 'studio.home', 'active' => [], 'can' => 'articles.view', 'hidden' => ! Studio::opens(auth()->user())]
        : ['label' => 'Articles', 'short' => 'Articles', 'icon' => 'align-left', 'rail' => 'align-left', 'route' => 'admin.articles.index', 'active' => ['admin.articles.index', 'admin.articles.create', 'admin.articles.claude', 'admin.articles.edit', 'admin.articles.revisions', 'admin.articles.settings'], 'can' => 'articles.view', 'children' => [
            ['label' => 'All articles', 'route' => 'admin.articles.index', 'active' => $articleScreens],
            ['label' => 'Videos', 'route' => 'admin.articles.index', 'params' => ['type' => 'video'], 'active' => $videoScreens],
            ['label' => 'New article', 'route' => 'admin.articles.claude', 'active' => $newScreens],
            ['label' => 'Calendar', 'route' => 'admin.articles.calendar', 'active' => ['admin.articles.calendar*']],
            ['label' => 'Categories', 'route' => 'admin.articles.categories', 'active' => ['admin.articles.categories*']],
            ['label' => 'Tags', 'route' => 'admin.articles.tags', 'active' => ['admin.articles.tags*']],
            ['label' => 'Studio settings', 'route' => 'admin.articles.settings', 'active' => ['admin.articles.settings*']],
        ]];

    // Separate studio menu, with a way back for people who also use the main dashboard.
    $studioNav = [
        ['label' => 'All articles', 'short' => 'Articles', 'icon' => 'align-left', 'rail' => 'align-left', 'route' => 'admin.articles.index', 'active' => $articleScreens, 'can' => 'articles.view'],
        ['label' => 'Videos', 'short' => 'Videos', 'icon' => 'play', 'rail' => 'play', 'route' => 'admin.articles.index', 'params' => ['type' => 'video'], 'active' => $videoScreens, 'can' => 'articles.view'],
        ['label' => 'New article', 'short' => 'New', 'icon' => 'plus', 'rail' => 'plus', 'route' => 'admin.articles.claude', 'active' => $newScreens, 'can' => 'articles.create'],
        ['label' => 'Calendar', 'short' => 'Calendar', 'icon' => 'calendar', 'rail' => 'calendar', 'route' => 'admin.articles.calendar', 'active' => ['admin.articles.calendar*'], 'can' => 'articles.view'],
        ['label' => 'Categories', 'short' => 'Categories', 'icon' => 'git-branch', 'rail' => 'git-branch', 'route' => 'admin.articles.categories', 'active' => ['admin.articles.categories*'], 'can' => 'articles.view'],
        ['label' => 'Tags', 'short' => 'Tags', 'icon' => 'tag', 'rail' => 'tag', 'route' => 'admin.articles.tags', 'active' => ['admin.articles.tags*'], 'can' => 'articles.view'],
        ['label' => 'Studio settings', 'short' => 'Settings', 'icon' => 'sliders', 'rail' => 'settings', 'route' => 'admin.articles.settings', 'active' => ['admin.articles.settings*'], 'can' => 'articles.view'],
    ];

    $nav = collect(Studio::here() ? $studioNav : [
        ['label' => 'Overview', 'short' => 'Overview', 'icon' => 'layout-grid', 'rail' => 'layout-grid', 'route' => 'dashboard', 'active' => ['dashboard']],
        ['label' => 'User & Security', 'short' => 'Security', 'icon' => 'shield-check', 'rail' => 'users', 'route' => 'admin.users.index', 'active' => ['admin.users.*', 'admin.roles.*', 'admin.permissions.*', 'admin.activity'], 'can' => ['users.view', 'roles.view', 'activity.view'], 'children' => [
            ['label' => 'Users', 'route' => 'admin.users.index', 'active' => ['admin.users.*'], 'can' => 'users.view'],
            ['label' => 'Roles & Permissions', 'route' => 'admin.roles.index', 'active' => ['admin.roles.*', 'admin.permissions.*'], 'can' => 'roles.view'],
            ['label' => 'Activity Log', 'route' => 'admin.activity', 'can' => 'activity.view'],
        ]],
        ['label' => 'Venues', 'short' => 'Venues', 'icon' => 'map-pin', 'rail' => 'map-pin', 'route' => 'admin.venues.index', 'active' => ['admin.venues.*'], 'can' => 'venues.view'],
        ['label' => 'Clubs', 'short' => 'Clubs', 'icon' => 'users', 'rail' => 'users', 'route' => 'admin.clubs.index', 'active' => ['admin.clubs.*'], 'can' => 'clubs.view'],
        ['label' => 'Sessions', 'short' => 'Sessions', 'icon' => 'calendar', 'rail' => 'calendar', 'route' => 'admin.sessions.index', 'active' => ['admin.sessions.*'], 'can' => 'sessions.view'],
        ['label' => 'Coaches', 'short' => 'Coaches', 'icon' => 'award', 'rail' => 'award', 'route' => 'admin.coaches.index', 'active' => ['admin.coaches.*'], 'can' => 'coaches.view',
            'badge' => auth()->user()?->can('coaches.view') ? rescue(fn () => \App\Models\Coach::where('status', 'pending')->count(), 0, report: false) : 0],
        ['label' => 'Locations', 'short' => 'Places', 'icon' => 'globe', 'rail' => 'globe', 'route' => 'admin.locations', 'active' => ['admin.locations*'], 'can' => 'venues.view'],
        ['label' => 'Reports', 'short' => 'Reports', 'icon' => 'megaphone', 'rail' => 'megaphone', 'route' => 'admin.reports.index', 'active' => ['admin.reports.*'], 'can' => 'venues.view'],
        // rescue(): an unmigrated database mustn't break every admin page.
        ['label' => 'Claims', 'short' => 'Claims', 'icon' => 'key', 'rail' => 'key', 'route' => 'admin.claims.index', 'active' => ['admin.claims.*'], 'can' => 'claims.view',
            'badge' => auth()->user()?->can('claims.view') ? rescue(fn () => \App\Models\ListingClaim::pending()->count(), 0, report: false) : 0],
        $articles,
        ['label' => 'Import', 'short' => 'Import', 'icon' => 'upload', 'rail' => 'upload', 'route' => 'admin.import', 'active' => ['admin.import*'], 'can' => ['venues.import', 'clubs.import']],
        ['label' => 'Content', 'short' => 'Content', 'icon' => 'pencil', 'rail' => 'pencil', 'route' => 'admin.pages', 'active' => ['admin.pages*', 'admin.menus*', 'admin.faqs*'], 'can' => ['pages.view', 'menus.view', 'faqs.view'], 'children' => [
            ['label' => 'Pages', 'route' => 'admin.pages', 'active' => ['admin.pages*'], 'can' => 'pages.view'],
            ['label' => 'Menus', 'route' => 'admin.menus', 'active' => ['admin.menus*'], 'can' => 'menus.view'],
            ['label' => 'FAQs', 'route' => 'admin.faqs', 'active' => ['admin.faqs*'], 'can' => 'faqs.view'],
        ]],
        ['label' => 'Contact', 'short' => 'Contact', 'icon' => 'mail', 'rail' => 'mail', 'route' => 'admin.contact', 'active' => ['admin.contact*'], 'can' => 'contact.view',
            'badge' => auth()->user()?->can('contact.view') ? rescue(fn () => \App\Models\ContactMessage::unread()->count(), 0, report: false) : 0,
            'children' => [
                ['label' => 'Messages', 'route' => 'admin.contact', 'active' => ['admin.contact', 'admin.contact.show']],
                ['label' => 'Forms', 'route' => 'admin.contact.forms', 'active' => ['admin.contact.forms*']],
                ['label' => 'Email templates', 'route' => 'admin.contact.templates', 'active' => ['admin.contact.templates*']],
                ['label' => 'Email provider', 'route' => 'admin.contact.email', 'active' => ['admin.contact.email']],
            ]],
        ['label' => 'Gear', 'short' => 'Gear', 'icon' => 'target', 'rail' => 'target', 'route' => 'admin.gear.paddles', 'active' => ['admin.gear.*'], 'can' => 'gear.view',
            'badge' => auth()->user()?->can('gear.view') ? rescue(fn () => \App\Models\PaddleQuestion::where('published', false)->whereNull('answer')->count() + \App\Models\PaddleReview::where('published', false)->count(), 0, report: false) : 0,
            'children' => [
                ['label' => 'Paddles', 'route' => 'admin.gear.paddles', 'active' => ['admin.gear.paddles*']],
                ['label' => 'Best paddles', 'route' => 'admin.gear.guides', 'active' => ['admin.gear.guides*']],
                ['label' => 'Brands and shops', 'route' => 'admin.gear.brands', 'active' => ['admin.gear.brands*', 'admin.gear.shops*']],
                ['label' => 'Questions and reviews', 'route' => 'admin.gear.inbox', 'active' => ['admin.gear.inbox', 'admin.gear.questions*', 'admin.gear.reviews*']],
            ]],
        ['label' => 'SEO', 'short' => 'SEO', 'icon' => 'search', 'rail' => 'search', 'route' => 'admin.seo', 'active' => ['admin.seo*'], 'can' => 'settings.view'],
        ['label' => 'System Settings', 'short' => 'Settings', 'icon' => 'sliders', 'rail' => 'settings', 'route' => 'admin.settings', 'active' => ['admin.settings*'], 'can' => 'settings.view'],
        ['label' => 'Database', 'short' => 'Database', 'icon' => 'database', 'rail' => 'database', 'route' => 'admin.database', 'active' => ['admin.database*'], 'role' => \App\Models\Role::SUPER_ADMIN],
    ])->filter(fn (array $item) => empty($item['hidden'])
        && (! isset($item['role']) || auth()->user()?->hasRole($item['role']))
        && (! isset($item['can']) || auth()->user()?->canAny((array) $item['can'])))
        // Sub-links can have their own permission; the parent then opens the first one left.
        ->map(function (array $item) {
            if (isset($item['children'])) {
                $item['children'] = array_values(array_filter($item['children'], fn (array $child) => ! isset($child['can']) || auth()->user()?->can($child['can'])));
                $item['route'] = $item['children'][0]['route'] ?? $item['route'];
            }

            return $item;
        });
    $home = Studio::here() ? route('studio.home') : route('dashboard');

    $href = fn (array $item) => isset($item['route']) ? route($item['route'], $item['params'] ?? []) : '#';
    $isActive = fn (array $item) => ! empty($item['active']) && request()->routeIs(...$item['active']);
@endphp

{{-- Mobile overlay --}}
<div
    x-show="sidebarOpen"
    x-transition.opacity
    x-cloak
    @click="sidebarOpen = false"
    class="fixed inset-0 z-40 bg-navy/60 lg:hidden"
></div>

{{-- Full sidebar: a drawer below lg, fixed on desktop, icons only when collapsed. --}}
<aside
    :class="{ '-translate-x-full': ! sidebarOpen }"
    class="fixed inset-y-0 left-0 z-50 flex w-64 max-w-[85vw] -translate-x-full flex-col overflow-hidden bg-court-deep text-white transition-[translate,width] duration-300 ease-in-out lg:w-56 lg:translate-x-0 lg:collapsed:w-16"
>
    <div class="flex shrink-0 items-center justify-between gap-2 px-3 pt-4 pb-3">
        <a href="{{ $home }}" class="group flex min-w-0 items-center gap-2.5 rounded-lg px-1 text-white no-underline focus-visible:outline-3 focus-visible:outline-white" title="{{ config('app.name') }}{{ Studio::here() ? ' · Article studio' : '' }}">
            <x-admin.brand-mark on-dark class="size-8" />
            <span class="grid min-w-0 transition-opacity duration-200 lg:collapsed:opacity-0">
                <x-admin.brand-name class="truncate font-display text-lg leading-5 font-bold whitespace-nowrap text-white" />
                <span class="truncate text-xs text-court-soft">{{ Studio::here() ? 'Article studio' : 'Admin' }}</span>
            </span>
        </a>
        <button type="button" @click="sidebarOpen = false" class="grid size-9 shrink-0 place-items-center rounded-lg text-white hover:bg-white/15 lg:hidden" aria-label="Close menu">
            <x-icon name="x" class="size-6" />
        </button>
    </div>

    <nav id="sidebar-nav" data-swap aria-label="Admin" class="flex flex-1 flex-col gap-0.5 overflow-x-hidden overflow-y-auto px-2.5 pb-3 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
        @foreach ($nav as $item)
            @php($active = $isActive($item))
            <a href="{{ $href($item) }}" title="{{ $item['label'] }}" @if ($active) aria-current="page" @endif @class([
                'flex min-h-10 shrink-0 items-center gap-2.5 rounded-lg px-3 font-bold no-underline transition focus-visible:outline-3 focus-visible:outline-offset-1 focus-visible:outline-white',
                'nav-active' => $active,
                'text-white hover:bg-white/15' => ! $active,
            ])>
                <x-icon :name="$item['icon']" class="size-5 shrink-0" />
                <span class="truncate whitespace-nowrap transition-opacity duration-200 lg:collapsed:opacity-0">{{ $item['label'] }}</span>
                @if ($item['badge'] ?? 0)
                    <span @class(['ml-auto rounded-full px-1.5 text-xs font-bold tabular-nums lg:collapsed:hidden', 'bg-court-deep text-white' => $active, 'bg-ball text-navy' => ! $active]) title="{{ $item['badge'] }} waiting">{{ $item['badge'] }}</span>
                @endif
            </a>

            @isset($item['children'])
                {{-- Animating grid-rows from 1fr to 0fr folds the sub-menu smoothly --}}
                <div class="grid shrink-0 grid-rows-[1fr] transition-[grid-template-rows,opacity] duration-300 ease-in-out lg:collapsed:grid-rows-[0fr] lg:collapsed:opacity-0">
                    <div class="overflow-hidden">
                        <div class="ml-5 flex flex-col gap-0.5 border-l-2 border-white/25 py-0.5 pl-2.5">
                            @foreach ($item['children'] as $child)
                                @php($childActive = (($child['active'] ?? [$child['route']]) && request()->routeIs(...($child['active'] ?? [$child['route']]))))
                                <a href="{{ route($child['route'], $child['params'] ?? []) }}" @if ($childActive) aria-current="page" @endif @class([
                                    'flex min-h-8 items-center rounded-md px-2.5 whitespace-nowrap no-underline transition focus-visible:outline-3 focus-visible:outline-white',
                                    'nav-active font-bold' => $childActive,
                                    'text-court-soft hover:bg-white/15 hover:text-white' => ! $childActive,
                                ])>{{ $child['label'] }}</a>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endisset
        @endforeach
    </nav>

    {{-- Phones have no account menu in the top bar, so the drawer keeps a way to log out. --}}
    @auth
        <form method="POST" action="{{ route('logout') }}" class="shrink-0 border-t border-white/25 px-2.5 py-2 md:hidden">
            @csrf
            <button class="flex min-h-10 w-full items-center gap-2.5 rounded-lg px-3 font-bold text-white hover:bg-white/15">
                <x-icon name="log-out" class="size-5" />
                Log out
            </button>
        </form>
    @endauth
</aside>

{{-- Compact rail: tablet only --}}
<aside class="fixed inset-y-0 left-0 z-30 hidden w-20 flex-col bg-court-deep text-white md:flex lg:hidden">
    <a href="{{ $home }}" class="flex shrink-0 flex-col items-center justify-center gap-1 px-1 pt-3 pb-2 text-white no-underline" title="{{ config('app.name') }}">
        <x-admin.brand-mark on-dark class="size-8" />
        <x-admin.brand-name accent="text-ball" class="max-w-full truncate px-1 font-display text-sm leading-none font-bold text-white" />
    </a>

    <nav id="rail-nav" data-swap aria-label="Admin" class="flex flex-1 flex-col gap-0.5 overflow-y-auto px-1.5 pb-2 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
        @foreach ($nav as $item)
            @php($active = $isActive($item))
            <a href="{{ $href($item) }}" title="{{ $item['label'] }}" @if ($active) aria-current="page" @endif @class([
                'flex min-h-12 shrink-0 flex-col items-center justify-center gap-0.5 rounded-lg px-1 py-1 text-center text-xs leading-tight font-bold no-underline transition focus-visible:outline-3 focus-visible:outline-white',
                'nav-active' => $active,
                'text-white hover:bg-white/15' => ! $active,
            ])>
                <x-icon :name="$item['rail']" class="size-5" />
                {{ $item['short'] }}{{ ($item['badge'] ?? 0) ? " ({$item['badge']})" : '' }}
            </a>

            @isset($item['children'])
                <div class="ml-2 flex shrink-0 flex-col gap-0.5 border-l-2 border-white/25 py-1 pl-1">
                    @foreach ($item['children'] as $child)
                        @php($childActive = (($child['active'] ?? [$child['route']]) && request()->routeIs(...($child['active'] ?? [$child['route']]))))
                        <a href="{{ route($child['route'], $child['params'] ?? []) }}" @class([
                            'block rounded-md px-1.5 py-1.5 text-[11px] leading-tight no-underline transition',
                            'nav-active font-bold' => $childActive,
                            'text-court-soft hover:text-white' => ! $childActive,
                        ])>{{ $child['label'] }}</a>
                    @endforeach
                </div>
            @endisset
        @endforeach
    </nav>
</aside>
