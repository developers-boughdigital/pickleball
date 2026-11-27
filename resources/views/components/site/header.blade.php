{{--
    The public site header, from the Narrandjeri venue page design (TDC001 / TDC002).
    Every public page uses it, so the menu is the same everywhere. Below 1060px the
    links fold into the Menu button; below 640px "Sign in" moves into the menu too.
    A page that isn't built yet links to its "Coming soon" page (ComingSoonController).
--}}
@php
    $soon = fn (string $page) => [route('soon', $page), request()->routeIs('soon') && request()->route('page') === $page];
    // rescue: this header is on every public page, so a database that isn't migrated yet mustn't break it.
    $learn = rescue(fn () => \App\Models\Article::live()->exists(), false, report: false)
        ? [route('university'), request()->routeIs('university', 'university.*')]
        : $soon('guides');

    // Label => [address, is this the current page].
    $nav = [
        // Venue pages and the venue list sit under "Find play", as in the design.
        'Find play' => [route('play'), request()->routeIs('play', 'play.*', 'explore.venues', 'explore.venue')],
        'Clubs' => [route('explore.clubs'), request()->routeIs('explore.clubs', 'explore.club')],
        'Coaches' => [route('explore.coaches'), request()->routeIs('explore.coaches')],
        'Calendar' => $soon('calendar'),
        'Learn' => $learn,
        'Gear' => $soon('gear'),
    ];
    $forClubs = route('home').'#for-clubs';
@endphp

<header class="sticky top-0 z-30 border-b border-line bg-white" x-data="{ open: false }" @spa-navigated.window="open = false" @keydown.escape.window="open = false">
    <div class="site-wrap flex h-[60px] items-center justify-between gap-8 sm:h-[72px] min-[1061px]:justify-start">
        <x-site.logo />

        <nav id="site-nav" data-swap aria-label="Main" class="hidden flex-1 gap-1 min-[1061px]:flex">
            @foreach ($nav as $label => [$href, $active])
                <a href="{{ $href }}" @class([
                    'px-3 py-2 font-bold text-navy no-underline',
                    'rounded-none shadow-[inset_0_-3px_0_var(--color-court)]' => $active,
                    'rounded-lg hover:bg-court-soft' => ! $active,
                ]) @if ($active) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>

        <div id="site-account" data-swap class="flex items-center gap-4">
            <a href="{{ $forClubs }}" class="hidden font-bold text-navy no-underline hover:text-court min-[1061px]:inline">For clubs</a>
            @auth
                @if (auth()->user()->isStaff())
                    <a href="{{ route('dashboard') }}" data-reload class="site-btn-outline hidden min-h-11 px-[18px] sm:inline-flex">Admin</a>
                @else
                    <a href="{{ route('account') }}" class="site-btn-outline hidden min-h-11 px-[18px] sm:inline-flex">My account</a>
                @endif
            @else
                <a href="{{ route('login') }}" class="site-btn-outline hidden min-h-11 px-[18px] sm:inline-flex">Sign in</a>
            @endauth
            <button type="button" class="inline-flex h-11 items-center gap-2 rounded-xl border-2 border-line-strong bg-white px-3.5 font-bold text-court min-[1061px]:hidden"
                @click="open = ! open" :aria-expanded="open.toString()" aria-controls="site-menu" aria-expanded="false">
                <span x-text="open ? 'Close' : 'Menu'">Menu</span>
            </button>
        </div>
    </div>

    {{-- The folded menu for tablets and phones. --}}
    <div id="site-menu" data-swap x-show="open" x-cloak x-transition.opacity.duration.150ms class="border-t border-line bg-white min-[1061px]:hidden">
        <nav aria-label="Main" class="site-wrap grid gap-1 py-3">
            @foreach ($nav as $label => [$href, $active])
                <a href="{{ $href }}" @class([
                    'rounded-lg px-3 py-3 text-lg font-bold no-underline',
                    'bg-court-soft text-court-deep' => $active,
                    'text-navy hover:bg-court-soft' => ! $active,
                ]) @if ($active) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
            <a href="{{ $forClubs }}" class="rounded-lg px-3 py-3 text-lg font-bold text-navy no-underline hover:bg-court-soft">For clubs</a>
            <div class="mt-2 flex flex-wrap gap-2 border-t border-line pt-4 pb-1">
                @auth
                    @if (auth()->user()->isStaff())
                        <a href="{{ route('dashboard') }}" data-reload class="site-btn-outline flex-1">Admin</a>
                    @else
                        <a href="{{ route('account') }}" class="site-btn-outline flex-1">My account</a>
                    @endif
                @else
                    <a href="{{ route('login') }}" class="site-btn-outline flex-1">Sign in</a>
                    <a href="{{ route('register') }}" class="site-btn-primary flex-1">Register</a>
                @endauth
            </div>
        </nav>
    </div>
</header>
