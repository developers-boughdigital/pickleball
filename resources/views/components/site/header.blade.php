{{-- Links fold into Menu below 1060px, and Sign in joins them below 640px. The links are edited in Content > Menus. --}}
@php
    use App\Models\MenuItem;

    $path = request()->path();
    $nav = collect(MenuItem::tree('main'))->map(fn (array $link) => [...$link, 'href' => MenuItem::href($link['url']), 'active' => MenuItem::isActive($link, $path)]);
    $extra = collect(MenuItem::tree('header_link'))->map(fn (array $link) => [...$link, 'href' => MenuItem::href($link['url'])]);
    // Players go to their account; coaches to their coach dashboard (which links to the account).
    $isCoach = auth()->check() && ! auth()->user()->isStaff() && rescue(fn () => auth()->user()->coach()->exists(), false, report: false);
@endphp

<header class="sticky top-0 z-30 border-b border-line bg-white" x-data="{ open: false }" @spa-navigated.window="open = false" @keydown.escape.window="open = false">
    <div class="site-wrap flex h-[60px] items-center justify-between gap-8 sm:h-[72px] min-[1061px]:justify-start">
        <x-site.logo />

        <nav id="site-nav" data-swap aria-label="Main" class="hidden flex-1 gap-1 min-[1061px]:flex">
            @foreach ($nav as $link)
                <a href="{{ $link['href'] }}" @if ($link['new_tab']) target="_blank" rel="noopener" @endif @class([
                    'px-3 py-2 font-bold text-navy no-underline hover:shadow-[inset_0_-3px_0_var(--color-court)]',
                    'shadow-[inset_0_-3px_0_var(--color-court)]' => $link['active'],
                ]) @if ($link['active']) aria-current="page" @endif>{{ $link['label'] }}</a>
            @endforeach
        </nav>

        <div id="site-account" data-swap class="flex items-center gap-4">
            @foreach ($extra as $link)
                <a href="{{ $link['href'] }}" @if ($link['new_tab']) target="_blank" rel="noopener" @endif class="hidden font-bold text-navy no-underline hover:text-court min-[1061px]:inline">{{ $link['label'] }}</a>
            @endforeach
            @auth
                @if (auth()->user()->isStaff())
                    <a href="{{ route('dashboard') }}" data-reload class="site-btn-outline hidden min-h-11 px-[18px] sm:inline-flex">Admin</a>
                @else
                    <a href="{{ route($isCoach ? 'coach.dashboard' : 'account') }}" class="site-btn-outline hidden min-h-11 px-[18px] sm:inline-flex">{{ $isCoach ? 'Coach dashboard' : 'My account' }}</a>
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
            @foreach ($nav->concat($extra) as $link)
                <a href="{{ $link['href'] }}" @if ($link['new_tab']) target="_blank" rel="noopener" @endif @class([
                    'justify-self-start px-3 py-3 text-lg font-bold text-navy no-underline hover:shadow-[inset_0_-3px_0_var(--color-court)]',
                    'shadow-[inset_0_-3px_0_var(--color-court)]' => $link['active'] ?? false,
                ]) @if ($link['active'] ?? false) aria-current="page" @endif>{{ $link['label'] }}</a>
            @endforeach
            <div class="mt-2 flex flex-wrap gap-2 border-t border-line pt-4 pb-1">
                @auth
                    @if (auth()->user()->isStaff())
                        <a href="{{ route('dashboard') }}" data-reload class="site-btn-outline flex-1">Admin</a>
                    @else
                        <a href="{{ route($isCoach ? 'coach.dashboard' : 'account') }}" class="site-btn-outline flex-1">{{ $isCoach ? 'Coach dashboard' : 'My account' }}</a>
                    @endif
                @else
                    <a href="{{ route('login') }}" class="site-btn-outline flex-1">Sign in</a>
                    <a href="{{ route('register') }}" class="site-btn-primary flex-1">Register</a>
                @endauth
            </div>
        </nav>
    </div>
</header>
