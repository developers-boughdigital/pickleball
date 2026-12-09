@props(['breadcrumb'])

@php($user = auth()->user())

{{-- Blue bar on phones; white bar with breadcrumb, search and account menu from md up. --}}
<header class="sticky top-0 z-20 flex h-14 items-center gap-2 bg-court-deep px-3 text-white md:border-b md:border-line md:bg-white md:px-4 md:text-navy lg:px-6">
    <button
        type="button"
        @click="toggleSidebar()"
        :aria-expanded="(sidebarOpen || ! collapsed).toString()"
        class="order-last ml-auto grid size-9 shrink-0 place-items-center rounded-lg transition hover:bg-white/15 focus-visible:outline-3 focus-visible:outline-white md:order-none md:-ml-2 md:text-court md:hover:bg-court-soft md:focus-visible:outline-court"
        aria-label="Toggle menu"
    >
        <x-icon name="menu" class="size-5" />
    </button>

    {{-- Inside the article studio the logo stays in the studio, like the sidebar's. --}}
    <a href="{{ \App\Support\Articles\Studio::here() ? route('studio.home') : route('dashboard') }}" class="shrink-0 md:hidden" aria-label="{{ config('app.name') }}">
        <x-admin.brand-mark on-dark class="size-7" />
    </a>

    <nav id="breadcrumb" data-swap class="flex min-w-0 items-center gap-2" aria-label="Breadcrumb">
        <span class="hidden text-muted sm:inline">{{ $breadcrumb[0] }}</span>
        <x-icon name="chevron-right" class="hidden size-4 text-line-strong sm:block" />
        <span class="truncate font-display text-lg leading-6 font-bold md:font-sans md:text-sm md:text-navy">{{ $breadcrumb[1] }}</span>
    </nav>

    <div class="hidden items-center gap-1.5 md:ml-auto md:flex lg:gap-3">
        <label
            class="relative hidden lg:block"
            @keydown.window.meta.k.prevent="$refs.search.focus()"
            @keydown.window.ctrl.k.prevent="$refs.search.focus()"
        >
            <span class="sr-only">Search the admin</span>
            <x-icon name="search" class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted" />
            <input
                type="search"
                x-ref="search"
                placeholder="Search admin"
                class="field w-52 pr-11 pl-8 xl:w-64"
            >
            <kbd class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 rounded-md border border-line px-1.5 py-0.5 font-sans text-xs text-muted">⌘K</kbd>
        </label>

        <button type="button" class="relative grid size-9 place-items-center rounded-lg text-court transition hover:bg-court-soft focus-visible:outline-3 focus-visible:outline-court" aria-label="Notifications">
            <x-icon name="bell" class="size-5" />
            <span class="absolute top-1.5 right-1.5 size-2 rounded-full bg-ball ring-2 ring-white"></span>
        </button>

        <span class="h-6 w-px bg-line"></span>

        <div x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false" class="relative">
            <button type="button" @click="open = ! open" :aria-expanded="open.toString()" aria-label="Account menu" class="flex min-h-9 items-center gap-2 rounded-lg px-1 transition hover:bg-court-soft focus-visible:outline-3 focus-visible:outline-court">
                <span class="grid size-7 place-items-center rounded-full bg-court text-xs font-bold text-white">{{ $user->initials() }}</span>
                <span class="hidden font-bold lg:block">{{ $user->name }}</span>
                <x-icon name="chevron-down" class="size-4 text-muted transition" ::class="open && 'rotate-180'" />
            </button>

            <div
                x-show="open"
                x-transition.origin.top.right
                x-cloak
                class="card absolute right-0 mt-2 w-64 p-2"
            >
                <div class="border-b border-line px-3 pt-1 pb-3">
                    <p class="truncate font-bold">{{ $user->name }}</p>
                    <p class="truncate text-sm text-muted">{{ $user->email }}</p>
                    @if ($user->roles->isNotEmpty())
                        <p class="mt-2 flex flex-wrap gap-1.5">
                            @foreach ($user->roles as $role)
                                <span class="badge-review">{{ $role->name }}</span>
                            @endforeach
                        </p>
                    @endif
                </div>
                <form method="POST" action="{{ route('logout') }}" class="pt-2">
                    @csrf
                    <button class="flex min-h-9 w-full items-center gap-2 rounded-md px-3 font-bold text-[#b42318] hover:bg-red-50">
                        <x-icon name="log-out" class="size-5" />
                        Log out
                    </button>
                </form>
            </div>
        </div>
    </div>
</header>
